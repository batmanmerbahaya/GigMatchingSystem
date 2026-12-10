<?php

namespace App\Support;

use App\Enums\JobCategory;
use App\Enums\SubmissionStatus;
use App\Models\Job;

/**
 * Words for the work step of the job tracker (UC06, UC07, UC14).
 *
 * Online jobs (Design & Digital, Data Entry & Admin) submit work for approval.
 * In-person jobs such as event crew, cleaning or delivery have nothing to
 * upload, so the same step reads "mark the job as done" and the employer
 * confirms it or sends it back. Only the words differ: the steps, rules and
 * data are the same for every job.
 */
final class WorkWording
{
    private function __construct(public readonly bool $inPerson) {}

    public static function for(Job|JobCategory $jobOrCategory): self
    {
        $category = $jobOrCategory instanceof Job ? $jobOrCategory->category : $jobOrCategory;

        return new self($category->isInPerson());
    }

    /**
     * The online wording or the in-person wording, for one-off sentences.
     */
    public function choose(string $online, string $inPerson): string
    {
        return $this->inPerson ? $inPerson : $online;
    }

    // Worker's side

    public function sectionTitle(): string
    {
        return $this->choose('Work submissions', 'Completion reports');
    }

    public function sectionSubtitle(): string
    {
        return $this->choose(
            'Only you and the other party can see and download these files.',
            'Only you and the other party can see these reports and photos.',
        );
    }

    public function formTitle(): string
    {
        return $this->choose('Submit work', 'Mark job as completed');
    }

    public function noteLabel(): string
    {
        return $this->choose('Note', 'Work carried out and hours');
    }

    public function notePlaceholder(): string
    {
        return $this->choose(
            'Describe the work submitted and anything the Contract Entity should review.',
            'For example: worked from 9 AM to 6 PM at the hall and packed up the chairs before leaving.',
        );
    }

    public function filesLabel(): string
    {
        return $this->choose('Files', 'Photos or files');
    }

    public function submitButton(): string
    {
        return $this->choose('Submit work', 'Mark as completed');
    }

    public function waitingNote(): string
    {
        return $this->choose(
            'Your latest submission is awaiting review. You may submit again if changes are requested.',
            'Your report is awaiting confirmation from the Contract Entity. If it is returned, you may mark the job as completed again.',
        );
    }

    public function nothingYet(): string
    {
        return $this->choose('No work has been submitted yet.', 'The job has not been marked as completed yet.');
    }

    /**
     * "Submission 2" or "Report 2".
     */
    public function item(int|string $number): string
    {
        return $this->choose('Submission', 'Report').' '.$number;
    }

    public function status(SubmissionStatus $status): string
    {
        if (! $this->inPerson) {
            return $status->label();
        }

        return match ($status) {
            SubmissionStatus::Pending => 'Awaiting confirmation',
            SubmissionStatus::Approved => 'Confirmed',
            SubmissionStatus::ChangesRequested => 'Returned',
        };
    }

    // Employer's side

    public function approveButton(): string
    {
        return $this->choose('Approve', 'Confirm');
    }

    public function approveQuestion(): string
    {
        return $this->choose(
            'Approve this submission? The Gig Worker may then finish the job.',
            'Confirm that the job has been completed? The Gig Worker may then finish the job.',
        );
    }

    public function approveYes(): string
    {
        return $this->choose('Yes, approve', 'Yes, confirm');
    }

    public function sendBackButton(): string
    {
        return $this->choose('Request changes', 'Return report');
    }

    public function sendBackQuestion(): string
    {
        return $this->choose('What should be changed?', 'What remains to be completed?');
    }

    public function sendBackSubmit(): string
    {
        return $this->choose('Send back for changes', 'Return report');
    }

    /**
     * "approved" or "confirmed", as in "approved automatically".
     */
    public function approvedWord(): string
    {
        return $this->choose('approved', 'confirmed');
    }

    // Next-step lines on the tracker and My Applications

    public function finishPrompt(): string
    {
        return $this->choose(
            'Your work has been approved. Select Finish Job to inform the Contract Entity that the job is finished.',
            'The Contract Entity has confirmed that the job is completed. Select Finish Job to finish it.',
        );
    }

    public function workerHint(): string
    {
        return $this->choose(
            'Submit your work below. Finish Job becomes available once a submission is approved.',
            'Upon completing the work, mark the job as completed below. Finish Job becomes available once the Contract Entity confirms it.',
        );
    }

    public function employerHint(int $days): string
    {
        return $this->choose(
            "The Gig Worker is carrying out the job. Review each submission below. A submission with no response for {$days} days is approved automatically.",
            "The Gig Worker is carrying out the job. Once it is marked as completed, confirm it below. A report with no response for {$days} days is confirmed automatically.",
        );
    }

    public function nextStart(): string
    {
        return $this->choose(
            'Submit your work through the job tracker when it is ready.',
            'Upon completing the work, mark the job as completed in the job tracker.',
        );
    }

    public function nextWaiting(string $employer): string
    {
        return $this->choose(
            "Your latest submission is awaiting review by {$employer}.",
            "Your report is awaiting confirmation by {$employer}.",
        );
    }

    public function nextSentBack(string $employer): string
    {
        return $this->choose(
            "{$employer} has requested changes. Review the comments and submit again.",
            "{$employer} has returned your report. Review the comments, then mark the job as completed again.",
        );
    }

    public function nextApproved(string $employer): string
    {
        return $this->choose(
            'Your work has been approved. Open the job tracker to finish the job.',
            "{$employer} has confirmed that the job is completed. Open the job tracker to finish the job.",
        );
    }
}
