<?php

namespace Tests\Feature;

use App\Enums\Reason;
use App\Models\Application;
use App\Models\Comment;
use App\Models\Job;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The comment box and Report listing are gone (COM-05, COM-06, REP-10,
 * REP-11). Uses real migrations, because SQLite rebuilds the jobs table.
 */
class RemovedFeaturesTest extends TestCase
{
    use DatabaseMigrations;

    public function test_the_job_tracker_has_no_comment_box_but_shows_each_not_finished_note(): void
    {
        $application = Application::factory()->started()->create();
        $employer = $application->job->employer;

        foreach ([['Old chat message', null], ['The back page is missing.', Reason::PartlyDone], ['Use the new logo.', Reason::Other]] as [$body, $reason]) {
            $comment = new Comment(['body' => $body]);
            $comment->forceFill(['application_id' => $application->id, 'user_id' => $employer->id, 'return_reason' => $reason])->save();
        }

        foreach ([[$application->worker, $employer->displayName()], [$employer, 'You']] as [$viewer, $who]) {
            $this->actingAs($viewer)->get(route('applications.show', $application))->assertOk()
                ->assertSeeInOrder(['id="work"', $who.' answered Not finished', 'Use the new logo.', 'Reason: Only part of the work was done', 'The back page is missing.'], false)
                ->assertDontSee('Old chat message')
                ->assertDontSee('Post comment')
                ->assertDontSee('id="thread"', false);
        }

        $this->post("/applications/{$application->id}/comments", ['body' => 'Hello'])->assertNotFound();
    }

    public function test_a_listing_cannot_be_reported(): void
    {
        $job = Job::factory()->create();

        $this->actingAs(User::factory()->gigWorker()->create())->get(route('worker.jobs.show', $job))->assertOk()->assertDontSee('Report');
        $this->post("/worker/jobs/{$job->id}/report", ['reason' => 'scam'])->assertNotFound();
        $this->get('/')->assertDontSee('report');
    }

    public function test_hidden_jobs_become_open_when_reports_are_removed(): void
    {
        [$hidden, $closed] = [Job::factory()->create(), Job::factory()->closed()->create()];
        $application = Application::factory()->for($hidden)->create();
        $migration = require database_path('migrations/2027_01_01_000002_remove_reports.php');

        $migration->down();
        DB::table('jobs')->where('id', $hidden->id)->update(['status' => 'hidden']);
        DB::table('reports')->insert(['job_id' => $hidden->id, 'user_id' => $application->user_id, 'reason' => 'scam']);
        $migration->up();

        $this->assertSame(['open', 'closed'], DB::table('jobs')->orderBy('id')->pluck('status')->all());
        $this->assertFalse(Schema::hasTable('reports'));
        $this->assertSame($hidden->id, $application->refresh()->job_id);
    }
}
