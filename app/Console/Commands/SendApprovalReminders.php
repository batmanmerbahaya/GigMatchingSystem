<?php

namespace App\Console\Commands;

use App\Enums\ApplicationStage;
use App\Enums\SubmissionStatus;
use App\Models\Submission;
use App\Notifications\ApprovalReminder;
use App\Support\Notifier;
use Illuminate\Console\Command;

/**
 * Approval reminder (UC13). Emails the Contract Entity once, when a
 * submission has waited gigs.approval_reminder_days for a response, to say
 * when it will be approved automatically. A submission that is already due
 * for automatic approval is left to gigs:auto-approve.
 *
 * Each reminder is recorded in approval_reminded_at, so a submission is never
 * reminded twice. If the email could not be sent, the mark is taken off again
 * and the next run tries again.
 */
class SendApprovalReminders extends Command
{
    protected $signature = 'gigs:approval-reminders';

    protected $description = 'Remind employers to respond to submissions that have waited a set number of days';

    public function handle(): int
    {
        $submissions = Submission::query()
            ->where('status', SubmissionStatus::Pending->value)
            ->where('submitted_at', '<=', now()->subDays((int) config('gigs.approval_reminder_days')))
            ->where('submitted_at', '>', now()->subDays((int) config('gigs.auto_approve_days')))
            ->whereNull('approval_reminded_at')
            ->whereHas('application', fn ($query) => $query->where('stage', ApplicationStage::Accepted->value))
            ->with('application.job.employer', 'application.worker')
            ->get();

        $sent = 0;

        foreach ($submissions as $submission) {
            // Claimed first, so two runs at the same moment can't both send it.
            $claimed = Submission::query()->whereKey($submission->id)->whereNull('approval_reminded_at')->update(['approval_reminded_at' => now()]);

            if ($claimed === 0) {
                continue;
            }

            if (Notifier::send($submission->application->job->employer, new ApprovalReminder($submission))) {
                $sent++;
            } else {
                Submission::query()->whereKey($submission->id)->update(['approval_reminded_at' => null]);
            }
        }

        $this->info("Sent {$sent} approval reminder(s).");

        return self::SUCCESS;
    }
}
