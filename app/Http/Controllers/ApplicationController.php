<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStage;
use App\Exceptions\MoveNotPossible;
use App\Http\Requests\ApplyJobRequest;
use App\Http\Requests\CancelJobRequest;
use App\Http\Requests\RejectRequest;
use App\Http\Requests\WithdrawRequest;
use App\Models\Application;
use App\Models\Job;
use App\Support\JobTracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * The job tracker (spec section 4). Each action moves an application
 * one stage forward, checked by ApplicationPolicy.
 */
class ApplicationController extends Controller
{
    /**
     * UC05 View Application: the worker's applications still in progress.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $inProgress = [ApplicationStage::Applied, ApplicationStage::Accepted];

        $applications = $user->applications()
            ->whereIn('stage', $inProgress)
            ->with([
                'job.location',
                'job.employer.contractEntity',
                'submissions' => fn ($query) => $query->orderByDesc('submitted_at')->orderByDesc('id'),
            ])
            ->orderByDesc('applied_at')
            ->paginate(10);

        // Summary tiles: how many applications sit at each stage.
        $stageCounts = $user->applications()
            ->whereIn('stage', $inProgress)
            ->toBase()
            ->selectRaw('stage, count(*) as total')
            ->groupBy('stage')
            ->pluck('total', 'stage');

        return view('applications.index', [
            'applications' => $applications,
            'stageCounts' => $stageCounts,
            // The Contract Entity clicked Finish job and is waiting for this worker.
            'toRespond' => $user->applications()
                ->where('stage', ApplicationStage::Accepted->value)
                ->whereNotNull('employer_finished_at')
                ->whereNull('worker_finished_at')
                ->count(),
        ]);
    }

    /**
     * UC16 View History for a Gig Worker: completed and ended applications,
     * optionally only the completed ones or only those that ended early.
     */
    public function history(Request $request): View
    {
        $finished = ApplicationStage::finishedStages();
        $ended = [ApplicationStage::Withdrawn, ApplicationStage::Rejected, ApplicationStage::Cancelled];
        $show = in_array($request->query('show'), ['done', 'ended'], true) ? $request->query('show') : 'all';

        $applications = $request->user()->applications()
            ->whereIn('stage', match ($show) {
                'done' => $finished,
                'ended' => $ended,
                default => [...$finished, ...$ended],
            })
            ->with('job.location', 'job.employer.contractEntity', 'reviews')
            ->orderByRaw('COALESCE(ended_at, completed_at, applied_at) DESC')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $user = $request->user();

        return view('applications.history', [
            'applications' => $applications,
            'show' => $show,
            'doneCount' => $user->applications()->whereIn('stage', $finished)->count(),
            'endedCount' => $user->applications()->whereIn('stage', $ended)->count(),
            'averageRating' => $user->averageRating(),
            'reviewCount' => $user->reviewsReceived()->count(),
        ]);
    }

    /**
     * UC03 Apply Job.
     */
    public function store(ApplyJobRequest $request, Job $job): RedirectResponse
    {
        try {
            $application = JobTracker::apply($request->user(), $job, $request->validated('message'));
        } catch (MoveNotPossible $refused) {
            return redirect()->route('worker.jobs.index')->with('error', $refused->getMessage());
        }

        return redirect()
            ->route('applications.show', $application)
            ->with('status', 'Application submitted. You will receive an email once the Contract Entity has made a decision.');
    }

    /**
     * UC17 Track Job Progress. Both parties see the tracker; phone numbers,
     * work and comments appear only from Accepted onwards.
     */
    public function show(Request $request, Application $application): View
    {
        Gate::authorize('view', $application);

        $application->load([
            'job.location',
            'job.employer.contractEntity',
            'worker.gigWorker',
            'submissions' => fn ($query) => $query->orderByDesc('submitted_at')->orderByDesc('id'),
            'submissions.files',
            'comments' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
            'comments.author',
            'reviews.reviewer',
        ]);

        $user = $request->user();

        // Number submissions from the oldest, so "Submission 1" is the first one sent.
        $submissionNumbers = $application->submissions
            ->reverse()
            ->values()
            ->mapWithKeys(fn ($submission, $index) => [$submission->id => $index + 1]);

        return view('applications.show', [
            'application' => $application,
            'job' => $application->job,
            'isWorker' => $user->id === $application->user_id,
            'otherParty' => $application->otherParty($user),
            'submissionNumbers' => $submissionNumbers,
            'myReview' => $application->reviews->firstWhere('reviewer_id', $user->id),
            'theirReview' => $application->reviews->first(fn ($review) => $review->reviewer_id !== $user->id),
        ]);
    }

    /**
     * UC04 Withdraw Application.
     */
    public function withdraw(WithdrawRequest $request, Application $application): RedirectResponse
    {
        JobTracker::withdraw($application, $request->reason(), $request->ownWords());

        return redirect()
            ->route('worker.applications.index')
            ->with('status', 'Application withdrawn.');
    }

    /**
     * UC12 accept: reveal phones, open the comment thread, reject the
     * other applicants and set the job to in progress.
     */
    public function accept(Application $application): RedirectResponse
    {
        Gate::authorize('accept', $application);

        JobTracker::accept($application);

        return redirect()
            ->route('applications.show', $application)
            ->with('status', 'Applicant accepted. The other applicants have been notified.');
    }

    /**
     * UC12 reject.
     */
    public function reject(RejectRequest $request, Application $application): RedirectResponse
    {
        JobTracker::reject($application, $request->reason(), $request->ownWords());

        return redirect()
            ->route('employer.jobs.show', $application->job_id)
            ->with('status', 'Applicant rejected.');
    }

    /**
     * Cancel job: the Contract Entity ends an accepted job before its start
     * date. JobTracker checks the date, so an old page gets a message.
     */
    public function cancel(CancelJobRequest $request, Application $application): RedirectResponse
    {
        JobTracker::cancel($application, $request->reason(), $request->ownWords());

        return redirect()
            ->route('employer.jobs.show', $application->job_id)
            ->with('status', 'Job cancelled. The Gig Worker has been notified by email. You may post this job again.');
    }
}
