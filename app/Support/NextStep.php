<?php

namespace App\Support;

use App\Enums\ApplicationStage;
use App\Enums\JobStatus;
use App\Enums\Turn;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;

/**
 * Whose turn is it, and what happens next, for one job and one of its parties.
 *
 * The green stub, Coming up, My Applications, My Postings and the job tracker
 * all ask here, so they can never disagree about the same job. Each page
 * only chooses which parts it shows.
 */
final class NextStep
{
    private function __construct(
        public readonly Turn $turn,
        private readonly Job $job,
        private readonly User $viewer,
        private readonly ?Application $application = null,
        private readonly int $waiting = 0,
    ) {}

    /**
     * One application, seen by the Gig Worker or the Contract Entity.
     */
    public static function forApplication(Application $application, User $viewer): self
    {
        $job = $application->job;

        $turn = match (true) {
            $application->isAt(ApplicationStage::Applied) => $job->hasEnded() ? Turn::EndDatePassed : Turn::Decision,
            $application->isAt(ApplicationStage::Completed) => Turn::Completed,
            ! $application->isAt(ApplicationStage::Accepted) => Turn::Ended,
            $application->awaitsResponseFrom($viewer) => Turn::Respond,
            $application->awaitsOtherParty($viewer) => Turn::AwaitingResponse,
            $viewer->id === $application->user_id && $application->wasNotFinished() => Turn::NotFinished,
            ! $job->hasStarted() => Turn::NotStarted,
            default => Turn::InProgress,
        };

        return new self($turn, $job, $viewer, $application, 1);
    }

    /**
     * One posted job, seen by its owner. Load it with withWaitingCount() and
     * contract.worker.
     */
    public static function forPosting(Job $job, User $owner): self
    {
        if ($job->contract !== null) {
            return self::forApplication($job->contract->setRelation('job', $job), $owner);
        }

        $turn = match (true) {
            $job->status !== JobStatus::Open => Turn::Ended,
            $job->hasEnded() => Turn::EndDatePassed,
            $job->waiting_count > 0 => Turn::Decision,
            default => Turn::NoApplicants,
        };

        return new self($turn, $job, $owner, waiting: (int) $job->waiting_count);
    }

    /**
     * The viewer has to do something before the job can move on.
     */
    public function needsViewer(): bool
    {
        return match ($this->turn) {
            Turn::Respond => true,
            Turn::Decision => ! $this->viewerIsWorker(),
            Turn::NotFinished, Turn::InProgress => $this->viewerIsWorker(),
            default => false,
        };
    }

    /**
     * A few words, for Coming up.
     */
    public function note(): string
    {
        $worker = $this->viewerIsWorker();

        return match ($this->turn) {
            Turn::NoApplicants => 'No applicants yet',
            Turn::Decision => $worker ? 'Pending decision' : $this->waiting.' '.($this->waiting === 1 ? 'applicant' : 'applicants').' pending',
            Turn::EndDatePassed => 'End date passed',
            Turn::Respond => 'Please respond',
            Turn::AwaitingResponse => 'Awaiting response',
            Turn::NotFinished => 'Not finished',
            Turn::NotStarted, Turn::InProgress => $worker ? 'In progress' : 'In progress with '.$this->application->worker->name,
            Turn::Completed => 'Completed',
            Turn::Ended => 'Ended',
        };
    }

    /**
     * What happens next, in a sentence.
     */
    public function text(): string
    {
        return $this->viewerIsWorker() ? $this->textForWorker() : $this->textForOwner();
    }

    private function textForWorker(): string
    {
        $employer = $this->job->employer->displayName();

        return match ($this->turn) {
            Turn::Decision => "Awaiting a decision from {$employer}.",
            Turn::EndDatePassed => 'The end date has passed and no applicant was accepted. Your application will be cancelled automatically.',
            Turn::Respond => "{$employer} has clicked Finish job. Please respond in the job tracker.",
            Turn::AwaitingResponse => "You clicked Finish job. Awaiting a response from {$employer}.",
            Turn::NotFinished => "{$employer} has answered Not finished. Complete the remaining work, then click Finish job again.",
            Turn::NotStarted => 'You have been accepted. The job starts on '.$this->job->start_date->format('j M Y').'.',
            Turn::Completed => "The job is Completed. Please submit your feedback for {$employer}.",
            Turn::Ended => 'This application has ended.',
            default => 'Click Finish job in the job tracker once the job is over.',
        };
    }

    private function textForOwner(): string
    {
        $worker = $this->application?->worker->name;

        return match ($this->turn) {
            Turn::NoApplicants => 'No one has applied yet.',
            Turn::Decision => $this->waiting === 1
                ? '1 Gig Worker has applied. Please review the application.'
                : "{$this->waiting} Gig Workers have applied. Please select one.",
            Turn::EndDatePassed => 'The end date of this job has passed, so its applicants can no longer be accepted. The job closes automatically.',
            Turn::Respond => "{$worker} has clicked Finish job. Please respond.",
            Turn::AwaitingResponse => "You clicked Finish job. Awaiting a response from {$worker}.",
            Turn::NotStarted => "{$worker} has been accepted. The job starts on ".$this->job->start_date->format('j M Y').'.',
            Turn::Completed => "The job is Completed. Please submit your feedback for {$worker}.",
            Turn::Ended => 'This job has ended.',
            default => "The job is in progress with {$worker}.",
        };
    }

    private function viewerIsWorker(): bool
    {
        return $this->viewer->id !== $this->job->user_id;
    }
}
