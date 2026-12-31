<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\Exceptions\MoveNotPossible;
use App\Models\Job;
use App\Support\JobTracker;
use Illuminate\Console\Command;

/**
 * Automatic closing (UC11). A job whose end date has passed with nobody
 * accepted is closed. Pending applications are cancelled and emailed. Jobs in
 * progress are left alone, because they close when payment is confirmed.
 */
class CloseEndedJobs extends Command
{
    protected $signature = 'gigs:close-ended';

    protected $description = 'Close jobs whose end date has passed with nobody accepted';

    public function handle(): int
    {
        $jobs = Job::query()
            ->whereIn('status', [JobStatus::Open->value, JobStatus::Hidden->value])
            ->whereDate('end_date', '<', today())
            ->get();

        $closed = 0;

        foreach ($jobs as $job) {
            try {
                JobTracker::closeEnded($job);
                $closed++;
            } catch (MoveNotPossible) {
                // Its owner closed it a moment ago.
            }
        }

        $this->info("Closed {$closed} job(s) past their end date.");

        return self::SUCCESS;
    }
}
