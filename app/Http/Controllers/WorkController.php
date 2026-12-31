<?php

namespace App\Http\Controllers;

use App\Http\Requests\NotFinishedRequest;
use App\Http\Requests\SubmitFilesRequest;
use App\Models\Application;
use App\Models\SubmissionFile;
use App\Support\JobTracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Submit files, Finish job and Not finished. The role of each route and the check that the
 * user is a party say who is acting; JobTracker checks the rest. Files are
 * stored on the private "local" disk; only their path is in the database.
 */
class WorkController extends Controller
{
    /**
     * UC06 Submit Files: a draft or the finished work.
     */
    public function submitFiles(SubmitFilesRequest $request, Application $application): RedirectResponse
    {
        JobTracker::submitFiles($application, $request->file('files'), $request->validated('note'));

        return redirect()
            ->to(route('applications.show', $application).'#files')
            ->with('status', 'Files submitted. Click Finish job once the job is over.');
    }

    /**
     * Finish job, by the Gig Worker.
     */
    public function finishAsWorker(Application $application): RedirectResponse
    {
        Gate::authorize('view', $application);

        return $this->finished($application, JobTracker::finishAsWorker($application), 'Contract Entity');
    }

    /**
     * UC13 Finish job, by the Contract Entity.
     */
    public function finishAsEmployer(Application $application): RedirectResponse
    {
        Gate::authorize('view', $application);

        return $this->finished($application, JobTracker::finishAsEmployer($application), 'Gig Worker');
    }

    /**
     * UC13 Not finished. The Gig Worker continues and clicks Finish job again.
     */
    public function notFinished(NotFinishedRequest $request, Application $application): RedirectResponse
    {
        JobTracker::notFinished($application, $request->reason(), $request->validated('comment'));

        return redirect()
            ->route('applications.show', $application)
            ->with('status', 'Marked as Not finished. The Gig Worker has been notified by email.');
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

    private function finished(Application $application, bool $completed, string $other): RedirectResponse
    {
        return redirect()
            ->route('applications.show', $application)
            ->with('status', $completed
                ? 'The job is Completed. You may now submit your feedback.'
                : "Finish job recorded. The {$other} has been asked by email to respond.");
    }
}
