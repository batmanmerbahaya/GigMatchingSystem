<?php

namespace App\Http\Controllers;

use App\Enums\ApprovalMethod;
use App\Http\Requests\RequestChangesRequest;
use App\Http\Requests\SubmitWorkRequest;
use App\Models\Application;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Support\JobTracker;
use App\Support\WorkWording;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Work submission and approval (spec section 5). Files are stored on the
 * private "local" disk; only their path is saved in the database.
 */
class WorkController extends Controller
{
    /**
     * UC06 Submit Work.
     */
    public function store(SubmitWorkRequest $request, Application $application): RedirectResponse
    {
        JobTracker::submitWork($application, $request->validated('note'), $request->file('files', []));

        return redirect()
            ->route('applications.show', $application)
            ->with('status', WorkWording::for($application->job)->choose(
                'Work submitted. The Contract Entity has been notified by email.',
                'Job marked as completed. The Contract Entity has been notified by email to confirm it.',
            ));
    }

    /**
     * UC13 Approve Submission. Approving moves the job to Completed.
     */
    public function approve(Submission $submission): RedirectResponse
    {
        Gate::authorize('respond', $submission);

        JobTracker::approve($submission, ApprovalMethod::Manual);

        return redirect()
            ->route('applications.show', $submission->application)
            ->with('status', WorkWording::for($submission->application->job)->choose(
                'Submission approved. The job is now Completed. Please confirm payment once the Gig Worker is paid.',
                'Completion confirmed. The job is now Completed. Please confirm payment once the Gig Worker is paid.',
            ));
    }

    /**
     * UC13 request changes. The comment is saved to the thread, linked to
     * the submission, and the worker uploads a new submission.
     */
    public function requestChanges(RequestChangesRequest $request, Submission $submission): RedirectResponse
    {
        JobTracker::requestChanges($submission, $request->validated('comment'));

        return redirect()
            ->route('applications.show', $submission->application)
            ->with('status', WorkWording::for($submission->application->job)->choose(
                'Changes requested. The Gig Worker has been notified by email.',
                'Report returned. The Gig Worker has been notified by email.',
            ));
    }

    /**
     * Download a submitted file. Only the two parties of the job may.
     */
    public function download(SubmissionFile $file): StreamedResponse
    {
        Gate::authorize('view', $file->submission->application);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($file->stored_path), 404);

        return $disk->download($file->stored_path, $file->original_name);
    }
}
