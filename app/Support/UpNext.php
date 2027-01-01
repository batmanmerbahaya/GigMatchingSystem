<?php

namespace App\Support;

use App\Enums\ApplicationStage;
use App\Enums\JobStatus;
use App\Enums\Turn;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the green stub says at the top of Find Jobs and My Postings: the jobs
 * that need this user first, then the ones they are only waiting for.
 *
 * NextStep decides what each job needs. This class chooses which jobs are
 * worth a message, their order and their button.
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

        return $items->filter()->sortBy('rank')->take(self::LIMIT)->values();
    }

    private static function forWorker(User $worker): Collection
    {
        return $worker->applications()
            ->where(fn ($query) => $query
                ->whereIn('stage', ApplicationStage::activeStages())
                ->orWhere(fn ($completed) => self::toReview($completed, $worker)))
            ->with([
                'job.employer.contractEntity',
                'notFinishedAnswers',
            ])
            ->orderByDesc('applied_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Application $application) => self::workerItem($application, $worker));
    }

    private static function workerItem(Application $application, User $worker): ?array
    {
        $next = NextStep::forApplication($application, $worker);

        $choice = match ($next->turn) {
            Turn::Respond => [0, 'Respond'],
            Turn::Completed => [1, 'Submit feedback'],
            Turn::NotFinished => [2, 'Open job tracker'],
            Turn::InProgress => [3, 'Open job tracker'],
            Turn::AwaitingResponse, Turn::NotStarted => [10, 'Open job tracker'],
            Turn::Decision => [12, 'Open job tracker'],
            default => null,
        };

        if ($choice === null) {
            return null;
        }

        [$rank, $button] = $choice;

        return self::item($rank, $application->job->title, $next->text(), $button, self::link($application, $button)) + [
            'step' => array_search($application->stage, ApplicationStage::mainFlow(), true) + 1,
            'label' => $application->stage->label(),
        ];
    }

    private static function forEmployer(User $employer): Collection
    {
        return $employer->jobs()
            ->where(fn ($query) => $query
                ->where('status', '!=', JobStatus::Closed->value)
                ->orWhereHas('contract', fn ($contract) => self::toReview($contract, $employer)))
            ->with('contract.worker')
            ->withWaitingCount()
            ->latest()
            ->get()
            ->map(fn (Job $job) => self::employerItem($job, $employer));
    }

    private static function employerItem(Job $job, User $employer): ?array
    {
        $next = NextStep::forPosting($job, $employer);

        $choice = match ($next->turn) {
            Turn::Respond => [0, 'Respond'],
            Turn::Decision => [1, 'Review applicants'],
            Turn::Completed => [2, 'Submit feedback'],
            default => null,
        };

        if ($choice === null) {
            return null;
        }

        [$rank, $button] = $choice;
        $url = $job->contract === null ? route('employer.jobs.show', $job) : self::link($job->contract, $button);

        return self::item($rank, $job->title, $next->text(), $button, $url) + ['step' => 0, 'label' => ''];
    }

    /**
     * Completed in the last days, and this user has not given feedback yet.
     */
    private static function toReview(Builder $query, User $user): void
    {
        $query->where('stage', ApplicationStage::Completed)
            ->where('completed_at', '>', now()->subDays((int) config('gigs.review_invite_days')))
            ->whereDoesntHave('reviews', fn ($review) => $review->where('reviewer_id', $user->id));
    }

    private static function link(Application $application, string $button): string
    {
        return route('applications.show', $application).match ($button) {
            'Submit feedback' => '#feedback',
            'Respond' => '#work',
            default => '',
        };
    }

    /**
     * Ranks below 10 need the user; 10 and above are only waiting.
     */
    private static function item(int $rank, string $title, string $text, string $button, string $url): array
    {
        return ['rank' => $rank, 'needs' => $rank < 10, 'title' => $title, 'text' => $text, 'button' => $button, 'url' => $url];
    }
}
