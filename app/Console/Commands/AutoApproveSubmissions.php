<?php

namespace App\Console\Commands;

use App\Enums\ApplicationStage;
use App\Enums\ApprovalMethod;
use App\Enums\SubmissionStatus;
use App\Exceptions\MoveNotPossible;
use App\Models\Submission;
use App\Support\JobTracker;
use Illuminate\Console\Command;

/**
 * Automatic approval (spec section 5). A pending submission with no
 * response from the Contract Entity within N days is approved, with
 * approval_method = automatic, which moves the job to Completed. Both
 * parties are emailed.
 */
class AutoApproveSubmissions extends Command
{
    protected $signature = 'gigs:auto-approve';

    protected $description = 'Approve pending submissions that had no response within the configured number of days';

    public function handle(): int
    {
        $days = (int) config('gigs.auto_approve_days');

        $submissions = Submission::query()
            ->where('status', SubmissionStatus::Pending->value)
            ->where('submitted_at', '<=', now()->subDays($days))
            ->whereHas('application', fn ($query) => $query->where('stage', ApplicationStage::Accepted->value))
            ->with('application')
            ->get();

        $approved = 0;

        foreach ($submissions as $submission) {
            try {
                JobTracker::approve($submission, ApprovalMethod::Automatic);
                $approved++;
            } catch (MoveNotPossible) {
                // The Contract Entity responded a moment ago.
            }
        }

        $this->info("Automatically approved {$approved} submission(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
