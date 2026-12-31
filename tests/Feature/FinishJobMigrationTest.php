<?php

namespace Tests\Feature;

use App\Models\Application;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Jobs that were under way before Finish job replaced Approve and Confirm
 * Payment. Uses real migrations instead of one transaction, because SQLite
 * rebuilds the tables.
 */
class FinishJobMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const FILE = 'migrations/2026_12_31_000001_replace_payment_with_finish_job.php';

    public function test_old_jobs_keep_their_place_in_the_new_stages(): void
    {
        $ids = Application::factory()->count(5)->accepted()->create()->pluck('id');
        [$working, $pending, $toPay, $confirmed, $rated] = $ids->all();
        $migration = require database_path(self::FILE);
        $migration->down();

        $at = now()->subDays(6)->startOfSecond()->toDateTimeString();
        DB::table('submissions')->insert(['application_id' => $pending, 'note' => 'Done', 'status' => 'pending', 'submitted_at' => $at, 'approval_reminded_at' => $at]);
        DB::table('submissions')->insert(['application_id' => $working, 'note' => 'Draft', 'status' => 'changes_requested', 'submitted_at' => $at]);
        foreach ([$toPay => 'completed', $confirmed => 'confirmed', $rated => 'rated'] as $id => $stage) {
            DB::table('applications')->where('id', $id)->update(['stage' => $stage, 'completed_at' => $at]);
        }

        $migration->up();

        $stages = DB::table('applications')->orderBy('id')->pluck('stage', 'id');
        $this->assertSame(['accepted', 'accepted', 'completed', 'completed', 'completed'], $stages->values()->all());
        $jobs = DB::table('jobs')->join('applications', 'applications.job_id', '=', 'jobs.id')->orderBy('applications.id')->pluck('jobs.status');
        $this->assertSame(['in_progress', 'in_progress', 'closed', 'closed', 'closed'], $jobs->all());

        // Work that was waiting for approval counts as the worker's click.
        $this->assertSame($at, DB::table('applications')->find($pending)->worker_finished_at);
        $this->assertSame($at, DB::table('applications')->find($pending)->finish_reminded_at);
        $this->assertNull(DB::table('applications')->find($working)->worker_finished_at);

        $this->assertSame(2, DB::table('submissions')->count());
        $this->assertFalse(Schema::hasColumns('applications', ['confirmed_at']));
        $this->assertFalse(Schema::hasColumn('submissions', 'approval_reminded_at'));
    }
}
