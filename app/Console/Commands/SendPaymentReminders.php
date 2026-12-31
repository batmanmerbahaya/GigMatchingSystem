<?php

namespace App\Console\Commands;

use App\Enums\ApplicationStage;
use App\Models\Application;
use App\Notifications\PaymentReminder;
use App\Support\Notifier;
use Illuminate\Console\Command;

/**
 * Payment confirmation reminder (spec section 11). Emails the Contract
 * Entity once, when gigs.payment_reminder_days have passed since the
 * completion time and payment is still not confirmed. The completion time is
 * when the approved work was submitted, so after an automatic approval the
 * reminder is already due and goes out on the next run.
 *
 * Each reminder is recorded in payment_reminded_at, so a job is never
 * reminded twice, and a reminder that was due while the scheduler was off
 * goes out the next time it runs. If the email could not be sent, the mark
 * is taken off again and the next run tries again.
 */
class SendPaymentReminders extends Command
{
    protected $signature = 'gigs:payment-reminders';

    protected $description = 'Remind employers to confirm payment for jobs completed a set number of days ago';

    public function handle(): int
    {
        $due = now()->subDays((int) config('gigs.payment_reminder_days'));

        $applications = Application::query()
            ->where('stage', ApplicationStage::Completed->value)
            ->where('completed_at', '<=', $due)
            ->whereNull('payment_reminded_at')
            ->with('job.employer', 'worker')
            ->get();

        $sent = 0;

        foreach ($applications as $application) {
            // Claimed first, so two runs at the same moment can't both send it.
            $claimed = Application::query()->whereKey($application->id)->whereNull('payment_reminded_at')->update(['payment_reminded_at' => now()]);

            if ($claimed === 0) {
                continue;
            }

            if (Notifier::send($application->job->employer, new PaymentReminder($application))) {
                $sent++;
            } else {
                Application::query()->whereKey($application->id)->update(['payment_reminded_at' => null]);
            }
        }

        $this->info("Sent {$sent} payment reminder(s).");

        return self::SUCCESS;
    }
}
