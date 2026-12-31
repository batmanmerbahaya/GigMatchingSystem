<?php

namespace App\Console\Commands;

use App\Exceptions\MoveNotPossible;
use App\Models\Application;
use App\Support\JobTracker;
use Illuminate\Console\Command;

/**
 * Automatic completion. When only one party has clicked Finish job and the
 * other has not responded within gigs.auto_complete_days, the job is
 * Completed and both parties are emailed.
 */
class CompleteUnansweredJobs extends Command
{
    protected $signature = 'gigs:auto-complete';

    protected $description = 'Complete jobs where one party clicked Finish job and the other did not respond in time';

    public function handle(): int
    {
        $applications = Application::query()->unansweredFor((int) config('gigs.auto_complete_days'))->get();

        $completed = 0;

        foreach ($applications as $application) {
            try {
                JobTracker::completeUnanswered($application);
                $completed++;
            } catch (MoveNotPossible) {
                // The other party responded a moment ago.
            }
        }

        $this->info("Completed {$completed} job(s) automatically.");

        return self::SUCCESS;
    }
}
