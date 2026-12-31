<?php

namespace App\Support;

use App\Enums\ApplicationStage;
use App\Enums\ApprovalMethod;
use App\Enums\JobStatus;
use App\Enums\Reason;
use App\Exceptions\MoveNotPossible;
use App\Models\Application;
use App\Models\Comment;
use App\Models\Job;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\ApplicationAccepted;
use App\Notifications\ApplicationCancelled;
use App\Notifications\ApplicationRejected;
use App\Notifications\FilesSubmitted;
use App\Notifications\FinishJobClicked;
use App\Notifications\JobCompleted;
use App\Notifications\NewApplication;
use App\Notifications\NotFinished;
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
 * Callers still check who the user is, with the policies. Give Feedback (UC19)
 * is not here, because it does not move the job.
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
    public static function withdraw(Application $application, Reason $reason, ?string $note = null): void
    {
        self::onApplication($application, function (Application $application) use ($reason, $note) {
            self::check($application->worker, 'withdraw', $application, 'This application can no longer be withdrawn.');

            $application->endAs(ApplicationStage::Withdrawn, $reason, $note);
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
            $others->each(fn (Application $other) => $other->endAs(ApplicationStage::Rejected, Reason::AnotherAccepted));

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
    public static function reject(Application $application, Reason $reason, ?string $note = null): void
    {
        $rejected = self::onApplication($application, function (Application $application, Job $job) use ($reason, $note) {
            self::check($job->employer, 'reject', $application, 'This applicant can no longer be rejected.');

            $application->endAs(ApplicationStage::Rejected, $reason, $note);

            return $application;
        });

        Notifier::send($rejected->worker, new ApplicationRejected($rejected));
    }

    /**
     * UC06 Submit Files, by the Gig Worker: a draft or the finished work. It
     * does not move the job and asks nothing of the Contract Entity. The files
     * go to the private "local" disk; only their path is saved in the database.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public static function submitFiles(Application $application, array $files, ?string $note = null): void
    {
        $submission = self::onApplication($application, function (Application $application) use ($files, $note) {
            self::check($application->worker, 'submitFiles', $application, match (true) {
                $application->isAt(ApplicationStage::Completed) => 'This job is already Completed.',
                $application->worker_finished_at !== null => 'You have clicked Finish job, so files can no longer be submitted.',
                default => 'Files can be submitted from the start date of the job.',
            });

            $submission = new Submission(['note' => $note]);
            $submission->application_id = $application->id;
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

        Notifier::send($submission->application->job->employer, new FilesSubmitted($submission));
    }

    /**
     * Finish job, by the Gig Worker. If the Contract Entity has clicked
     * already, the job is Completed.
     *
     * @return bool whether the job is now Completed
     */
    public static function finishAsWorker(Application $application): bool
    {
        $finished = self::onApplication($application, function (Application $application, Job $job) {
            self::check($application->worker, 'finish', $application, self::whyNotFinish($application, $application->worker));

            $application->worker_finished_at = now();
            $application->save();

            return self::completeIfBothFinished($application, $job);
        });

        return self::tellFinished($finished, $finished->job->employer);
    }

    /**
     * UC13 Finish job, by the Contract Entity. If the Gig Worker has clicked
     * already, the job is Completed.
     *
     * @return bool whether the job is now Completed
     */
    public static function finishAsEmployer(Application $application): bool
    {
        $finished = self::onApplication($application, function (Application $application, Job $job) {
            self::check($job->employer, 'finish', $application, self::whyNotFinish($application, $job->employer));

            $application->employer_finished_at = now();
            $application->save();

            return self::completeIfBothFinished($application, $job);
        });

        return self::tellFinished($finished, $finished->worker);
    }

    /**
     * UC13 Not finished. This counts as the Contract Entity's response: the
     * Gig Worker's click is taken away and the days stop. The reason and the
     * note are saved as one comment, so the worker knows what is missing. The
     * note is optional, except for Other, where it is the reason.
     */
    public static function notFinished(Application $application, Reason $reason, ?string $note = null): void
    {
        $comment = self::onApplication($application, function (Application $application, Job $job) use ($reason, $note) {
            self::check($job->employer, 'notFinished', $application, $application->isAt(ApplicationStage::Completed)
                ? 'This job is already Completed.'
                : 'You have already responded to this.');

            $application->worker_finished_at = null;
            $application->finish_reminded_at = null;
            $application->save();

            $comment = new Comment(['body' => $note ?? '']);
            $comment->return_reason = $reason;
            $comment->application_id = $application->id;
            $comment->user_id = $job->user_id;
            $comment->save();

            return $comment->setRelation('application', $application);
        });

        Notifier::send($comment->application->worker, new NotFinished($comment->application, $comment));
    }

    /**
     * By the scheduled task: one party clicked Finish job and the other did
     * not respond in time.
     */
    public static function completeUnanswered(Application $application): void
    {
        $completed = self::onApplication($application, function (Application $application, Job $job) {
            if ($application->autoCompletesAt()?->isFuture() ?? true) {
                throw new MoveNotPossible('This job is not due to be completed automatically.');
            }

            return self::complete($application, $job, ApprovalMethod::Automatic);
        });

        self::tellCompleted($completed);
    }

    /**
     * Cancel job, by the Contract Entity, before the start date. The job is
     * closed and the phone numbers are hidden again.
     */
    public static function cancel(Application $application, Reason $reason, ?string $note = null): void
    {
        $cancelled = self::onApplication($application, function (Application $application, Job $job) use ($reason, $note) {
            self::check($job->employer, 'cancel', $application, $application->isAt(ApplicationStage::Accepted)
                ? 'A job can be cancelled only before its start date. Please use Finish job.'
                : 'This job can no longer be cancelled.');

            $application->endAs(ApplicationStage::Cancelled, $reason, $note);

            $job->status = JobStatus::Closed;
            $job->save();

            return $application;
        });

        self::tellCancelled(collect([$cancelled]), ApplicationCancelled::JOB_CANCELLED);
    }

    /**
     * UC11 Close Job, by its owner.
     *
     * @return int the number of pending applications that were cancelled
     */
    public static function close(Job $job, Reason $reason, ?string $note = null): int
    {
        return self::closeListing($job, ApplicationCancelled::JOB_CLOSED, $reason, $note);
    }

    /**
     * UC11, by the scheduled task: the end date has passed with nobody accepted.
     */
    public static function closeEnded(Job $job): int
    {
        return self::closeListing($job, ApplicationCancelled::JOB_ENDED, Reason::EndDatePassed);
    }

    /**
     * UC20 Delete Account: open jobs are closed, pending applications are
     * cancelled and the user is anonymised. Refused while the user has
     * accepted work that is not yet Completed.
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
                throw new MoveNotPossible('You cannot delete your account while you have an accepted job that is not yet Completed.');
            }

            $cancelled = collect();

            if ($user->isContractEntity()) {
                foreach ($jobs->whereIn('status', [JobStatus::Open, JobStatus::Hidden]) as $job) {
                    $cancelled = $cancelled->merge($job->closeListing(Reason::AccountDeleted));
                }
            } else {
                $user->applications()->where('stage', ApplicationStage::Applied->value)->get()
                    ->each(fn (Application $application) => $application->endAs(ApplicationStage::Cancelled, Reason::AccountDeleted));
            }

            $user->anonymise();

            return $cancelled;
        });

        self::tellCancelled($cancelled, ApplicationCancelled::ACCOUNT_DELETED);
    }

    private static function completeIfBothFinished(Application $application, Job $job): Application
    {
        return $application->worker_finished_at !== null && $application->employer_finished_at !== null
            ? self::complete($application, $job, ApprovalMethod::Manual)
            : $application;
    }

    /**
     * The last step. The job closes at the same moment.
     */
    private static function complete(Application $application, Job $job, ApprovalMethod $method): Application
    {
        $application->approved_at = now();
        $application->approval_method = $method;
        $application->moveTo(ApplicationStage::Completed);

        $job->status = JobStatus::Closed;
        $job->save();

        return $application;
    }

    /**
     * After the first click the other party is asked to respond. After the
     * second, both are told that the job is Completed.
     */
    private static function tellFinished(Application $application, User $other): bool
    {
        $completed = $application->isAt(ApplicationStage::Completed);

        $completed
            ? self::tellCompleted($application)
            : Notifier::send($other, new FinishJobClicked($application));

        return $completed;
    }

    private static function tellCompleted(Application $application): void
    {
        Notifier::send([$application->worker, $application->job->employer], new JobCompleted($application));
    }

    private static function whyNotFinish(Application $application, User $user): string
    {
        return match (true) {
            $application->isAt(ApplicationStage::Completed) => 'This job is already Completed.',
            $application->finishedAt($user) !== null => 'You have already clicked Finish job.',
            default => 'Finish job is available from the start date of the job.',
        };
    }

    private static function closeListing(Job $job, string $email, Reason $reason, ?string $note = null): int
    {
        $cancelled = self::onJob($job->id, function (Job $job) use ($reason, $note) {
            self::check($job->employer, 'close', $job, 'This job can no longer be closed.');

            if ($reason === Reason::EndDatePassed && ! $job->hasEnded()) {
                throw new MoveNotPossible('The end date of this job has not passed.');
            }

            return $job->closeListing($reason, $note);
        });

        self::tellCancelled($cancelled, $email);

        return $cancelled->count();
    }

    /**
     * @param  Collection<int, Application>  $cancelled
     */
    private static function tellCancelled(Collection $cancelled, string $email): void
    {
        foreach ($cancelled as $application) {
            Notifier::send($application->worker, new ApplicationCancelled($application, $email));
        }
    }

    /**
     * The policy's rule, asked again now that the record is locked.
     */
    private static function check(User $user, string $ability, Job|Application $record, string $refusal): void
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
}
