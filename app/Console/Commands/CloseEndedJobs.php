<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\Models\Job;
use App\Notifications\ApplicationCancelled;
use App\Support\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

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
        $ids = Job::query()
            ->whereIn('status', [JobStatus::Open->value, JobStatus::Hidden->value])
            ->whereDate('end_date', '<', today())
            ->pluck('id');

        $closed = 0;

        foreach ($ids as $id) {
            $cancelled = DB::transaction(function () use ($id) {
                // Locked and checked again, in case the employer closed it a moment ago.
                $job = Job::query()->whereKey($id)->lockForUpdate()->first();

                if ($job === null || ! $job->hasEnded() || ! in_array($job->status, [JobStatus::Open, JobStatus::Hidden], true)) {
                    return null;
                }

                return $job->closeListing();
            });

            if ($cancelled === null) {
                continue;
            }

            $closed++;

            foreach ($cancelled as $application) {
                Notifier::send($application->worker, new ApplicationCancelled($application, ApplicationCancelled::JOB_ENDED));
            }
        }

        $this->info("Closed {$closed} job(s) past their end date.");

        return self::SUCCESS;
    }
}
