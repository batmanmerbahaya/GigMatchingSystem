<?php

namespace App\Support;

use App\Enums\ApplicationStage;
use App\Enums\JobStatus;
use App\Enums\SubmissionStatus;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The "Coming up" tickets on Find Jobs and My Postings: this user's next jobs,
 * soonest first. A pale date means the job is not certain yet.
 */
final class ComingUp
{
    public const SHOWN = 4;

    /**
     * @return Collection<int, array{job: Job, url: string, sure: bool, note: string, date: Carbon, today: bool, when: string}>
     */
    public static function for(User $user): Collection
    {
        $items = $user->isContractEntity() ? self::forEmployer($user) : self::forWorker($user);

        return $items
            ->sortBy(fn (array $item) => [$item['job']->start_date->toDateString(), $item['job']->title])
            ->values()
            ->map(fn (array $item) => $item + self::when($item['job']));
    }

    private static function forWorker(User $worker): Collection
    {
        return $worker->applications()
            ->whereIn('stage', [ApplicationStage::Applied, ApplicationStage::Accepted, ApplicationStage::Completed])
            ->whereHas('job', fn ($query) => $query->whereDate('end_date', '>=', today()))
            ->with([
                'job.location',
                'submissions' => fn ($query) => $query->orderByDesc('submitted_at')->orderByDesc('id'),
            ])
            ->get()
            ->map(fn (Application $application) => [
                'job' => $application->job,
                'url' => route('applications.show', $application),
                'sure' => $application->stage !== ApplicationStage::Applied,
                'note' => self::workerNote($application),
            ]);
    }

    private static function workerNote(Application $application): string
    {
        $words = WorkWording::for($application->job);

        return match ($application->stage) {
            ApplicationStage::Applied => 'Pending decision',
            ApplicationStage::Completed => 'Pending payment',
            default => $application->submissions->first()?->status === SubmissionStatus::Pending
                ? $words->choose('Submission under review', 'Report under review')
                : 'In progress',
        };
    }

    private static function forEmployer(User $employer): Collection
    {
        return $employer->jobs()
            ->whereIn('status', [JobStatus::Open, JobStatus::InProgress])
            ->whereDate('end_date', '>=', today())
            ->with('location', 'contract.worker')
            ->withCount(['applications as waiting_count' => fn ($query) => $query->where('stage', ApplicationStage::Applied->value)])
            ->get()
            ->map(fn (Job $job) => [
                'job' => $job,
                'url' => route('employer.jobs.show', $job),
                'sure' => $job->status === JobStatus::InProgress,
                'note' => match (true) {
                    $job->contract !== null => 'In progress with '.$job->contract->worker->name,
                    $job->waiting_count > 0 => $job->waiting_count.' '.($job->waiting_count === 1 ? 'applicant' : 'applicants').' pending',
                    default => 'No applicants yet',
                },
            ]);
    }

    /**
     * @return array{date: Carbon, today: bool, when: string}
     */
    private static function when(Job $job): array
    {
        $days = (int) today()->diffInDays($job->start_date, false);
        $until = $job->end_date->gt($job->start_date) ? ', until '.$job->end_date->format('D j M') : '';

        return [
            'date' => $days <= 0 ? today() : $job->start_date,
            'today' => $days <= 0,
            'when' => match (true) {
                $days <= 0 => $job->end_date->isSameDay(today()) ? 'Today' : 'Ongoing, until '.$job->end_date->format('D j M'),
                $days === 1 => 'Tomorrow'.$until,
                default => "In {$days} days".$until,
            },
        ];
    }
}
