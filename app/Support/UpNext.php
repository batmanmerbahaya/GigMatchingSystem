<?php

namespace App\Support;

use App\Enums\ApplicationStage;
use App\Enums\JobStatus;
use App\Enums\SubmissionStatus;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What the green stub says at the top of Find Jobs and My Postings: the jobs
 * that need this user first, then the ones they are only waiting for.
 *
 * It only shows what UC05, UC10, UC13 to UC15, UC18 and UC20 already show,
 * and links to those pages.
 */
final class UpNext
{
    private const LIMIT = 6;

    /**
     * @return Collection<int, array{needs: bool, title: string, text: string, button: string, url: string, step: int, label: string}>
     */
    public static function for(User $user): Collection
    {
        if (! $user->hasVerifiedEmail()) {
            return collect();
        }

        $items = $user->isContractEntity() ? self::forEmployer($user) : self::forWorker($user);

        return $items->sortBy('rank')->take(self::LIMIT)->values();
    }

    private static function forWorker(User $worker): Collection
    {
        $applications = $worker->applications()
            ->whereIn('stage', [ApplicationStage::Applied, ApplicationStage::Accepted, ApplicationStage::Completed, ApplicationStage::Confirmed])
            ->with([
                'job.employer.contractEntity',
                'submissions' => fn ($query) => $query->orderByDesc('submitted_at')->orderByDesc('id'),
                'reviews',
            ])
            ->orderByDesc('applied_at')
            ->orderByDesc('id')
            ->get();

        return $applications
            ->map(fn (Application $application) => self::workerItem($application, $worker))
            ->filter()
            ->values();
    }

    private static function workerItem(Application $application, User $worker): ?array
    {
        $job = $application->job;
        $employer = $job->employer->displayName();
        $words = WorkWording::for($job);
        $latest = $application->submissions->first();

        [$rank, $text, $button] = match ($application->stage) {
            ApplicationStage::Confirmed => $application->reviews->contains('reviewer_id', $worker->id)
                ? [null, null, null]
                : [0, "Payment has been confirmed. Please submit your feedback for {$employer}.", 'Submit feedback'],
            ApplicationStage::Accepted => match (true) {
                $application->submissions->contains('status', SubmissionStatus::Approved) => [1, $words->nextApproved($employer), 'Finish job'],
                $latest?->status === SubmissionStatus::ChangesRequested => [2, $words->nextSentBack($employer), 'Open job tracker'],
                $latest?->status === SubmissionStatus::Pending => [10, $words->nextWaiting($employer), 'Open job tracker'],
                default => [3, $words->nextStart(), 'Open job tracker'],
            },
            ApplicationStage::Completed => [11, "You have marked this job as finished. Awaiting payment confirmation from {$employer}.", 'Open job tracker'],
            default => [12, "Awaiting a decision from {$employer}.", 'Open job tracker'],
        };

        if ($rank === null) {
            return null;
        }

        $step = array_search($application->stage, ApplicationStage::mainFlow(), true);

        return self::item($rank, $job->title, $text, $button, route('applications.show', $application).($button === 'Submit feedback' ? '#feedback' : ''))
            + ['step' => $step + 1, 'label' => $application->stage->label()];
    }

    private static function forEmployer(User $employer): Collection
    {
        $jobs = $employer->jobs()
            ->where(fn ($query) => $query
                ->whereHas('contract', fn ($contract) => $contract->whereIn('stage', [ApplicationStage::Accepted, ApplicationStage::Completed, ApplicationStage::Confirmed]))
                ->orWhere('status', JobStatus::Open->value))
            ->with([
                'contract.worker',
                'contract.reviews',
                'contract.submissions' => fn ($query) => $query->orderByDesc('submitted_at')->orderByDesc('id'),
            ])
            ->withCount(['applications as waiting_count' => fn ($query) => $query->where('stage', ApplicationStage::Applied->value)])
            ->latest()
            ->get();

        return $jobs
            ->map(fn (Job $job) => self::employerItem($job, $employer))
            ->filter()
            ->values();
    }

    private static function employerItem(Job $job, User $employer): ?array
    {
        $contract = $job->contract;

        if ($contract === null) {
            return $job->waiting_count > 0
                ? self::item(0, $job->title, ($job->waiting_count === 1 ? '1 Gig Worker has applied. Please review the application.' : $job->waiting_count.' Gig Workers have applied. Please select one.'), 'Review applicants', route('employer.jobs.show', $job)) + ['step' => 0, 'label' => '']
                : null;
        }

        $worker = $contract->worker->name;
        $words = WorkWording::for($job);
        $pending = $contract->submissions->first()?->status === SubmissionStatus::Pending;

        [$rank, $text, $button] = match (true) {
            $contract->stage === ApplicationStage::Accepted && $pending => [1, $words->choose("{$worker} has submitted work for your review.", "{$worker} has marked the job as completed. Please review it."), $words->choose('Review submission', 'Review report')],
            $contract->stage === ApplicationStage::Completed => [2, "{$worker} has finished the job. Please confirm payment once it has been made.", 'Confirm payment'],
            $contract->stage === ApplicationStage::Confirmed && ! $contract->reviews->contains('reviewer_id', $employer->id) => [3, "Payment has been confirmed. Please submit your feedback for {$worker}.", 'Submit feedback'],
            default => [null, null, null],
        };

        if ($rank === null) {
            return null;
        }

        return self::item($rank, $job->title, $text, $button, route('applications.show', $contract).($button === 'Submit feedback' ? '#feedback' : ''))
            + ['step' => 0, 'label' => ''];
    }

    /**
     * Ranks below 10 need the user; 10 and above are only waiting.
     */
    private static function item(int $rank, string $title, string $text, string $button, string $url): array
    {
        return ['rank' => $rank, 'needs' => $rank < 10, 'title' => $title, 'text' => $text, 'button' => $button, 'url' => $url];
    }
}
