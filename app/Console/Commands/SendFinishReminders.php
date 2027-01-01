<?php

namespace App\Console\Commands;

use App\Models\Application;
use App\Notifications\FinishReminder;
use App\Support\Notifier;
use Illuminate\Console\Command;

/**
 * Finish job reminder. Emails the party who has not responded once, after
 * gigs.finish_reminder_days, to say when the job will be Completed
 * automatically. A job that is already due is left to gigs:auto-complete.
 *
 * Each reminder is recorded in finish_reminded_at, so nobody is reminded
 * twice for the same click. If the email could not be sent, the mark is taken
 * off again and the next run tries again.
 */
class SendFinishReminders extends Command
{
    protected $signature = 'gigs:finish-reminders';

    protected $description = 'Remind the party who has not responded to Finish job';

    public function handle(): int
    {
        $applications = Application::query()
            ->unansweredFor((int) config('gigs.finish_reminder_days'))
            ->whereNull('finish_reminded_at')
            ->with('job.employer', 'worker')
            ->get()
            ->filter(fn (Application $application) => $application->autoCompletesAt()->isFuture());

        $sent = 0;

        foreach ($applications as $application) {
            // Claimed first, so two runs at the same moment can't both send it.
            // A job that was answered a moment ago is no longer unanswered.
            $claimed = Application::query()->whereKey($application->id)
                ->unansweredFor((int) config('gigs.finish_reminder_days'))
                ->whereNull('finish_reminded_at')
                ->update(['finish_reminded_at' => now()]);

            if ($claimed === 0) {
                continue;
            }

            $late = $application->awaitsResponseFrom($application->worker) ? $application->worker : $application->job->employer;

            if (Notifier::send($late, new FinishReminder($application))) {
                $sent++;
            } else {
                Application::query()->whereKey($application->id)->update(['finish_reminded_at' => null]);
            }
        }

        $this->info("Sent {$sent} Finish job reminder(s).");

        return self::SUCCESS;
    }
}
