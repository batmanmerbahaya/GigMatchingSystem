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

    private const NEXT = 'migrations/2027_01_01_000001_separate_files_from_finish_job.php';

    private const ANSWERS = 'migrations/2027_01_01_000004_turn_comments_into_not_finished_answers.php';

    private const LAST = 'migrations/2027_01_01_000003_simplify_comments.php';

    public function test_old_jobs_keep_their_place_in_the_new_stages(): void
    {
        $ids = Application::factory()->count(5)->accepted()->create()->pluck('id');
        [$working, $pending, $toPay, $confirmed, $rated] = $ids->all();
        $migration = require database_path(self::FILE);
        $next = require database_path(self::NEXT);
        $last = require database_path(self::LAST);
        $answers = require database_path(self::ANSWERS);
        $answers->down();
        $last->down();
        $next->down();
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
        $next->up();
        $last->up();
        $answers->up();
    }

    public function test_the_approved_date_is_gone_and_can_come_back_from_the_completed_date(): void
    {
        $completed = Application::factory()->completed()->create();
        $accepted = Application::factory()->accepted()->create();
        $migration = require database_path('migrations/2027_01_01_000005_remove_approved_at_from_applications.php');
        $this->assertFalse(Schema::hasColumn('applications', 'approved_at'));

        $migration->down();
        $this->assertSame($completed->completed_at->toDateTimeString(), DB::table('applications')->find($completed->id)->approved_at);
        $this->assertNull(DB::table('applications')->find($accepted->id)->approved_at);

        $migration->up();
        $this->assertFalse(Schema::hasColumn('applications', 'approved_at'));
    }

    /**
     * Before Submit files, every click was a submission and Not finished was its status.
     */
    public function test_old_clicks_become_files_and_old_answers_keep_their_reason(): void
    {
        $application = Application::factory()->started()->workerFinished()->create();
        $employer = $application->job->user_id;
        $next = require database_path(self::NEXT);
        $last = require database_path(self::LAST);
        $answers = require database_path(self::ANSWERS);
        $answers->down();
        $last->down();
        $next->down();
        $this->assertSame(['pending'], DB::table('submissions')->pluck('status')->all());
        DB::table('submissions')->delete();

        $submit = fn (array $values) => DB::table('submissions')->insertGetId($values + ['application_id' => $application->id, 'note' => null, 'return_reason' => null, 'submitted_at' => now()]);
        $comment = fn (int $submission, int $author, string $body) => DB::table('comments')->insertGetId(['application_id' => $application->id, 'submission_id' => $submission, 'user_id' => $author, 'body' => $body]);

        $draft = $submit(['note' => 'Draft', 'status' => 'changes_requested']);
        $noReason = $comment($draft, $employer, 'Bigger prices, please.');
        $later = $comment($draft, $employer, 'And the logo.');
        $click = $submit(['status' => 'changes_requested', 'return_reason' => 'files_missing']);
        $withReason = $comment($click, $employer, 'There is no file.');
        $onlyFile = $submit(['status' => 'pending']);
        DB::table('submission_files')->insert(['submission_id' => $onlyFile, 'original_name' => 'a.pdf', 'stored_path' => 'x/a.pdf', 'file_type' => 'application/pdf', 'file_size' => 1]);

        $next->up();

        // The click without a note or file is gone, but not the answer to it.
        $this->assertSame([$draft, $onlyFile], DB::table('submissions')->orderBy('id')->pluck('id')->all());
        $this->assertSame([$noReason => 'other', $later => null, $withReason => 'files_missing'], DB::table('comments')->orderBy('id')->pluck('return_reason', 'id')->all());
        $this->assertNull(DB::table('comments')->find($withReason)->submission_id);
        $this->assertNotNull($application->refresh()->worker_finished_at);
        $this->assertFalse(Schema::hasColumn('submissions', 'status'));

        // The notes keep their text and reason without the two old columns.
        $last->up();
        $this->assertEqualsCanonicalizing(['id', 'application_id', 'user_id', 'body', 'return_reason', 'created_at'], Schema::getColumnListing('comments'));
        $this->assertSame('files_missing', DB::table('comments')->find($withReason)->return_reason);

        // Only the answers stay, in their own table. An empty note becomes no note.
        DB::table('comments')->where('id', $withReason)->update(['body' => '']);
        $answers->up();
        $this->assertFalse(Schema::hasTable('comments'));
        $this->assertEqualsCanonicalizing(['id', 'application_id', 'reason', 'note', 'created_at'], Schema::getColumnListing('not_finished_answers'));
        $this->assertSame([$noReason => 'Bigger prices, please.', $withReason => null], DB::table('not_finished_answers')->orderBy('id')->pluck('note', 'id')->all());
        $this->assertSame([$noReason => 'other', $withReason => 'files_missing'], DB::table('not_finished_answers')->orderBy('id')->pluck('reason', 'id')->all());

        // And back: the writer is the owner of the job again.
        $answers->down();
        $this->assertSame([$employer, $employer], DB::table('comments')->pluck('user_id')->all());
        $answers->up();
    }
}
