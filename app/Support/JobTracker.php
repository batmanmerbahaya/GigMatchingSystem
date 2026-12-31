<?php

namespace App\Support;

use App\Enums\ApplicationStage;
use App\Enums\ApprovalMethod;
use App\Enums\JobStatus;
use App\Enums\SubmissionStatus;
use App\Exceptions\MoveNotPossible;
use App\Models\Application;
use App\Models\Comment;
use App\Models\Job;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\ApplicationAccepted;
use App\Notifications\ApplicationCancelled;
use App\Notifications\ApplicationRejected;
use App\Notifications\ChangesRequested;
use App\Notifications\JobCompleted;
use App\Notifications\NewApplication;
use App\Notifications\NewSubmission;
use App\Notifications\SubmissionApproved;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * Every move on the job tracker, for the pages and the scheduled tasks.
 *
 * Each move does the same four things, in this order:
 *
 *   1. Lock the job, so anyone else acting on it has to wait.
 *   2. Read it again and check the same rule as the page did (the policies).
 *   3. Save.
 *   4. Send the emails, once everything is saved.
 *
 * If somebody else acted first, step 2 throws MoveNotPossible and nothing is
 * saved or sent. The job is always locked before its application, so two moves
 * can never wait for each other.
 *
 * Callers still check who the user is, with the policies. Confirm Payment
 * (UC14) and Give Feedback (UC19) are not here yet.
 */
final class JobTracker
{
    /**
     * UC03 Apply Job.
     */
    public static function apply(User $worker, Job $job, ?string $message): Application
    {
        $application = self::onJob($job->id, function (Job $job) use ($worker, $message) {
            if ($job->applications()->where('user_id', $worker->id)->exists()) {
                throw new MoveNotPossible('You have already applied for this job.');
            }

            self::check($worker, 'apply', $job, 'This job is no longer open.');

            $application = new Application(['message' => $message]);
            $application->job_id = $job->id;
            $application->user_id = $worker->id;
            $application->moveTo(ApplicationStage::Applied);

            return $application->setRelation('job', $job);
        });

        Notifier::send($application->job->employer, new NewApplication($application));

        return $application;
    }

    /**
     * UC04 Withdraw Application.
     */
    public static function withdraw(Application $application): void
    {
        self::onApplication($application, function (Application $application) {
            self::check($application->worker, 'withdraw', $application, 'This application can no longer be withdrawn.');

            $application->moveTo(ApplicationStage::Withdrawn);
        });
    }

    /**
     * UC12 accept. The job is now in progress and the other applicants are rejected.
     */
    public static function accept(Application $application): void
    {
        [$accepted, $rejected] = self::onApplication($application, function (Application $application, Job $job) {
            self::check($job->employer, 'accept', $application, 'This applicant can no longer be accepted.');

            $application->moveTo(ApplicationStage::Accepted);

            $job->status = JobStatus::InProgress;
            $job->save();

            $others = $job->applications()->where('stage', ApplicationStage::Applied->value)->get();
            $others->each(fn (Application $other) => $other->moveTo(ApplicationStage::Rejected));

            return [$application, $others];
        });

        Notifier::send($accepted->worker, new ApplicationAccepted($accepted));

        foreach ($rejected as $other) {
            Notifier::send($other->worker, new ApplicationRejected($other, anotherApplicantAccepted: true));
        }
    }

    /**
     * UC12 reject.
     */
    public static function reject(Application $application): void
    {
        $rejected = self::onApplication($application, function (Application $application, Job $job) {
            self::check($job->employer, 'reject', $application, 'This applicant can no longer be rejected.');

            $application->moveTo(ApplicationStage::Rejected);

            return $application;
        });

        Notifier::send($rejected->worker, new ApplicationRejected($rejected));
    }

    /**
     * UC06 Submit Work. The files go to the private "local" disk; only their
     * path is saved in the database.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public static function submitWork(Application $application, string $note, array $files = []): Submission
    {
        $submission = self::onApplication($application, function (Application $application, Job $job) use ($note, $files) {
            self::check($application->worker, 'submitWork', $application, $application->hasPendingSubmission()
                ? WorkWording::for($job)->choose(
                    'You already have a submission awaiting review.',
                    'You have already marked this job as completed. It is awaiting confirmation from the Contract Entity.',
                )
                : 'Work can no longer be submitted for this job.');

            $submission = new Submission(['note' => $note]);
            $submission->application_id = $application->id;
            $submission->status = SubmissionStatus::Pending;
            $submission->submitted_at = now();
            $submission->save();

            foreach ($files as $file) {
                $path = $file->store('submissions/'.$application->id, 'local');

                if ($path === false) {
                    throw new RuntimeException('Could not store the uploaded file.');
                }

                $submission->files()->create([
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'stored_path' => $path,
                    'file_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'file_size' => $file->getSize(),
                ]);
            }

            return $submission->setRelation('application', $application);
        });

        Notifier::send($submission->application->job->employer, new NewSubmission($submission));

        return $submission;
    }

    /**
     * UC13 Approve Submission, by the Contract Entity or by the scheduled
     * task. The job is then Completed, and the completion time is when the
     * approved work was submitted, not when it was approved.
     */
    public static function approve(Submission $submission, ApprovalMethod $method): void
    {
        $approved = self::onSubmission($submission, function (Submission $submission, Application $application) use ($method) {
            $submission->status = SubmissionStatus::Approved;
            $submission->save();

            $application->approved_at = now();
            $application->approval_method = $method;
            $application->moveTo(ApplicationStage::Completed, $submission->submitted_at);

            return $submission;
        });

        $application = $approved->application;

        Notifier::send($application->worker, new SubmissionApproved($approved, $method));

        // After a manual approval the page itself tells the Contract Entity.
        if ($method === ApprovalMethod::Automatic) {
            Notifier::send($application->job->employer, new JobCompleted($application));
        }
    }

    /**
     * UC13 request changes. The comment is saved to the thread, linked to the
     * submission, and the worker can submit again.
     */
    public static function requestChanges(Submission $submission, string $body): void
    {
        $comment = self::onSubmission($submission, function (Submission $submission, Application $application) use ($body) {
            $submission->status = SubmissionStatus::ChangesRequested;
            $submission->save();

            $comment = new Comment(['body' => $body, 'submission_id' => $submission->id]);
            $comment->application_id = $application->id;
            $comment->user_id = $application->job->user_id;
            $comment->save();

            return $comment->setRelation('submission', $submission);
        });

        Notifier::send($comment->submission->application->worker, new ChangesRequested($comment->submission, $comment));
    }

    /**
     * UC11 Close Job, by its owner.
     *
     * @return int the number of pending applications that were cancelled
     */
    public static function close(Job $job): int
    {
        return self::closeListing($job, ApplicationCancelled::JOB_CLOSED);
    }

    /**
     * UC11, by the scheduled task: the end date has passed with nobody accepted.
     */
    public static function closeEnded(Job $job): int
    {
        return self::closeListing($job, ApplicationCancelled::JOB_ENDED);
    }

    /**
     * UC20 Delete Account: open jobs are closed, pending applications are
     * cancelled and the user is anonymised. Refused while the user has
     * accepted work that is not yet Confirmed.
     */
    public static function deleteAccount(User $user): void
    {
        // Read before the transaction, so that everything after the locks is up to date.
        $jobIds = $user->isContractEntity()
            ? $user->jobs()->where('status', '!=', JobStatus::Closed->value)->pluck('id')
            : $user->applications()->whereIn('stage', [ApplicationStage::Applied, ...ApplicationStage::unfinishedStages()])->pluck('job_id');

        $cancelled = DB::transaction(function () use ($user, $jobIds) {
            $jobs = Job::query()->whereKey($jobIds)->orderBy('id')->lockForUpdate()->get();

            if ($user->hasUnfinishedWork()) {
                throw new MoveNotPossible('You cannot delete your account while you have accepted work that is not yet confirmed.');
            }

            $cancelled = collect();

            if ($user->isContractEntity()) {
                foreach ($jobs->whereIn('status', [JobStatus::Open, JobStatus::Hidden]) as $job) {
                    $cancelled = $cancelled->merge($job->closeListing());
                }
            } else {
                $user->applications()->where('stage', ApplicationStage::Applied->value)->get()
                    ->each(fn (Application $application) => $application->moveTo(ApplicationStage::Cancelled));
            }

            $user->anonymise();

            return $cancelled;
        });

        self::tellCancelled($cancelled, ApplicationCancelled::ACCOUNT_DELETED);
    }

    private static function closeListing(Job $job, string $reason): int
    {
        $cancelled = self::onJob($job->id, function (Job $job) use ($reason) {
            self::check($job->employer, 'close', $job, 'This job can no longer be closed.');

            if ($reason === ApplicationCancelled::JOB_ENDED && ! $job->hasEnded()) {
                throw new MoveNotPossible('The end date of this job has not passed.');
            }

            return $job->closeListing();
        });

        self::tellCancelled($cancelled, $reason);

        return $cancelled->count();
    }

    /**
     * @param  Collection<int, Application>  $cancelled
     */
    private static function tellCancelled(Collection $cancelled, string $reason): void
    {
        foreach ($cancelled as $application) {
            Notifier::send($application->worker, new ApplicationCancelled($application, $reason));
        }
    }

    /**
     * The policy's rule, asked again now that the record is locked.
     */
    private static function check(User $user, string $ability, Job|Application|Submission $record, string $refusal): void
    {
        if (Gate::forUser($user)->denies($ability, $record)) {
            throw new MoveNotPossible($refusal);
        }
    }

    /**
     * @template T
     *
     * @param  Closure(Job): T  $move
     * @return T
     */
    private static function onJob(int $jobId, Closure $move): mixed
    {
        return DB::transaction(fn () => $move(Job::query()->whereKey($jobId)->lockForUpdate()->firstOrFail()));
    }

    /**
     * @template T
     *
     * @param  Closure(Application, Job): T  $move
     * @return T
     */
    private static function onApplication(Application $application, Closure $move): mixed
    {
        return self::onJob($application->job_id, function (Job $job) use ($application, $move) {
            $locked = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            return $move($locked->setRelation('job', $job), $job);
        });
    }

    /**
     * A response to a submission, which must still be waiting for one.
     *
     * @template T
     *
     * @param  Closure(Submission, Application): T  $move
     * @return T
     */
    private static function onSubmission(Submission $submission, Closure $move): mixed
    {
        return self::onApplication($submission->application, function (Application $application, Job $job) use ($submission, $move) {
            $locked = Submission::query()->whereKey($submission->id)->lockForUpdate()->firstOrFail();
            $locked->setRelation('application', $application);

            self::check($job->employer, 'respond', $locked, WorkWording::for($job)->choose(
                'This submission has already been answered.',
                'This report has already been answered.',
            ));

            return $move($locked, $application);
        });
    }
}
