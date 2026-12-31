<?php

namespace App\Support;

use App\Enums\ApplicationStage;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the green stub says at the top of Find Jobs and My Postings: the jobs
 * that need this user first, then the ones they are only waiting for.
 *
 * It only shows what UC05, UC09, UC12, UC13, UC17 and UC19 already show,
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
            ->where(fn ($query) => $query
                ->whereIn('stage', [ApplicationStage::Applied, ApplicationStage::Accepted])
                ->orWhere(fn ($completed) => self::toReview($completed, $worker)))
            ->with([
                'job.employer.contractEntity',
                'submissions' => fn ($query) => $query->orderByDesc('submitted_at')->orderByDesc('id'),
            ])
            ->orderByDesc('applied_at')
            ->orderByDesc('id')
            ->get();

        return $applications->map(fn (Application $application) => self::workerItem($application, $worker));
    }

    private static function workerItem(Application $application, User $worker): array
    {
        $job = $application->job;
        $employer = $job->employer->displayName();
        $step = array_search($application->stage, ApplicationStage::mainFlow(), true);

        [$rank, $button] = match (true) {
            $application->awaitsResponseFrom($worker) => [0, 'Respond'],
            $application->isAt(ApplicationStage::Completed) => [1, 'Submit feedback'],
            $application->isAt(ApplicationStage::Applied) => [12, 'Open job tracker'],
            $application->awaitsOtherParty($worker), ! $job->hasStarted() => [10, 'Open job tracker'],
            default => [$application->wasNotFinished() ? 2 : 3, 'Open job tracker'],
        };

        $text = $application->isAt(ApplicationStage::Completed)
            ? "The job is Completed. Please submit your feedback for {$employer}."
            : self::workerNext($application, $worker);

        return self::item($rank, $job->title, $text, $button, self::link($application, $button))
            + ['step' => $step + 1, 'label' => $application->stage->label()];
    }

    /**
     * What happens next with an application in progress, for the stub and My
     * Applications.
     */
    public static function workerNext(Application $application, User $worker): string
    {
        $employer = $application->job->employer->displayName();

        return match (true) {
            $application->isAt(ApplicationStage::Applied) => "Awaiting a decision from {$employer}.",
            $application->awaitsResponseFrom($worker) => "{$employer} has clicked Finish job. Please respond in the job tracker.",
            $application->awaitsOtherParty($worker) => "You clicked Finish job. Awaiting a response from {$employer}.",
            $application->wasNotFinished() => "{$employer} has answered Not finished. Review the note, then click Finish job again.",
            ! $application->job->hasStarted() => 'You have been accepted. The job starts on '.$application->job->start_date->format('j M Y').'.',
            default => 'Click Finish job in the job tracker once the job is over.',
        };
    }

    private static function forEmployer(User $employer): Collection
    {
        $jobs = $employer->jobs()
            ->where(fn ($query) => $query
                ->whereHas('contract', fn ($contract) => $contract->where(fn ($either) => $either
                    ->where(fn ($clicked) => $clicked->where('stage', ApplicationStage::Accepted)->whereNotNull('worker_finished_at'))
                    ->orWhere(fn ($completed) => self::toReview($completed, $employer))))
                ->orWhere(fn ($open) => $open->open()))
            ->with('contract.worker')
            ->withCount(['applications as waiting_count' => fn ($query) => $query->where('stage', ApplicationStage::Applied->value)])
            ->latest()
            ->get();

        return $jobs
            ->map(fn (Job $job) => self::employerItem($job))
            ->filter()
            ->values();
    }

    private static function employerItem(Job $job): ?array
    {
        $contract = $job->contract;

        if ($contract === null) {
            return $job->waiting_count > 0
                ? self::item(1, $job->title, ($job->waiting_count === 1 ? '1 Gig Worker has applied. Please review the application.' : $job->waiting_count.' Gig Workers have applied. Please select one.'), 'Review applicants', route('employer.jobs.show', $job)) + ['step' => 0, 'label' => '']
                : null;
        }

        $worker = $contract->worker->name;

        [$rank, $text, $button] = $contract->isAt(ApplicationStage::Completed)
            ? [2, "The job is Completed. Please submit your feedback for {$worker}.", 'Submit feedback']
            : [0, "{$worker} has clicked Finish job. Please respond.", 'Respond'];

        return self::item($rank, $job->title, $text, $button, self::link($contract, $button))
            + ['step' => 0, 'label' => ''];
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
