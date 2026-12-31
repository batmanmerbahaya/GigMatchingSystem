<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReviewRequest;
use App\Models\Application;
use App\Models\Review;
use App\Models\User;
use App\Notifications\ReviewWritten;
use App\Support\Notifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * UC19 Give Feedback. Optional, once the job is Completed or was cancelled
 * after acceptance, one rating per party per job. It does not change the job
 * tracker. When a review can be read is decided in Application.
 */
class FeedbackController extends Controller
{
    /**
     * The reviews of one user, each beside the other party's review of the
     * same job, newest first.
     */
    public function index(User $user): View
    {
        Gate::authorize('viewReviews', $user);

        return view('reviews.index', [
            'user' => $user->load('contractEntity'),
            'reviews' => $user->reviewsReceived()->visible()
                ->with('reviewer.contractEntity', 'application.job', 'application.reviews')
                ->latest()
                ->latest('id')
                ->paginate(10),
        ]);
    }

    public function store(StoreReviewRequest $request, Application $application): RedirectResponse
    {
        $user = $request->user();

        try {
            $isFirst = DB::transaction(function () use ($request, $application, $user) {
                // If both parties write at once, only one of them is first.
                Application::query()->whereKey($application->id)->lockForUpdate()->first();

                $review = new Review($request->validated());
                $review->application_id = $application->id;
                $review->reviewer_id = $user->id;
                $review->reviewee_id = $application->otherParty($user)->id;
                $review->save();

                return $application->reviews()->count() === 1;
            });
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', 'You have already rated this job.');
        }

        if ($isFirst) {
            Notifier::send($application->otherParty($user), new ReviewWritten($application));
        }

        // Rating from a History page returns there; otherwise to the tracker.
        if ($request->input('return') === 'history') {
            return redirect()
                ->route($user->isGigWorker() ? 'worker.history' : 'employer.history')
                ->with('status', 'Thank you for your feedback.');
        }

        return redirect()
            ->route('applications.show', $application)
            ->with('status', 'Thank you for your feedback.');
    }
}
