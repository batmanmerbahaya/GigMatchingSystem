<?php

namespace Tests\Feature;

use App\Enums\ApplicationStage;
use App\Enums\ApprovalMethod;
use App\Enums\JobStatus;
use App\Models\Application;
use App\Notifications\ApplicationCancelled;
use App\Notifications\FinishJobClicked;
use App\Notifications\JobCompleted;
use Closure;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Two people act on the same job at the same moment (L8). In each test the
 * first check passes, then somebody else's change is saved, and only then
 * does the request carry on. The second move must be refused, so the job and
 * its application always agree.
 */
class JobTrackerClashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    /**
     * Run the other person's change once, just after the page's own check of
     * this ability has passed.
     */
    private function justAfterChecking(string $ability, Closure $change): void
    {
        $done = false;

        Gate::after(function ($user, string $checked, ?bool $result) use ($ability, $change, &$done) {
            if ($checked === $ability && $result && ! $done) {
                $done = true;
                $change();
            }
        });
    }

    private function accepted(Application $application): void
    {
        DB::table('applications')->where('id', $application->id)
            ->update(['stage' => ApplicationStage::Accepted->value, 'accepted_at' => now()]);
        DB::table('jobs')->where('id', $application->job_id)->update(['status' => JobStatus::InProgress->value]);
    }

    private function completedByTheTask(Application $application): void
    {
        DB::table('applications')->where('id', $application->id)->update([
            'stage' => ApplicationStage::Completed->value,
            'completed_at' => now(),
            'approval_method' => ApprovalMethod::Automatic->value,
        ]);
        DB::table('jobs')->where('id', $application->job_id)->update(['status' => JobStatus::Closed->value]);
    }

    public function test_withdrawing_is_refused_when_the_worker_was_just_accepted(): void
    {
        $application = Application::factory()->create();
        $this->justAfterChecking('withdraw', fn () => $this->accepted($application));

        $this->actingAs($application->worker)
            ->patch(route('worker.applications.withdraw', $application), ['reason' => 'not_available'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(ApplicationStage::Accepted, $application->refresh()->stage);
        $this->assertNull($application->ended_at);
        $this->assertSame(JobStatus::InProgress, $application->job->refresh()->status);
    }

    public function test_accepting_is_refused_when_the_worker_just_withdrew(): void
    {
        $application = Application::factory()->create();
        $this->justAfterChecking('accept', fn () => DB::table('applications')->where('id', $application->id)
            ->update(['stage' => ApplicationStage::Withdrawn->value, 'ended_at' => now()]));

        $this->actingAs($application->job->employer)
            ->patch(route('employer.applications.accept', $application))
            ->assertSessionHas('error', 'This applicant can no longer be accepted.');

        $this->assertSame(ApplicationStage::Withdrawn, $application->refresh()->stage);
        $this->assertSame(JobStatus::Open, $application->job->refresh()->status);
        Notification::assertNothingSent();
    }

    public function test_rejecting_is_refused_when_the_worker_just_withdrew(): void
    {
        $application = Application::factory()->create();
        $this->justAfterChecking('reject', fn () => DB::table('applications')->where('id', $application->id)
            ->update(['stage' => ApplicationStage::Withdrawn->value, 'ended_at' => now()]));

        $this->actingAs($application->job->employer)
            ->patch(route('employer.applications.reject', $application), ['reason' => 'experience_not_suitable'])
            ->assertSessionHas('error');

        $this->assertSame(ApplicationStage::Withdrawn, $application->refresh()->stage);
        Notification::assertNothingSent();
    }

    public function test_closing_is_refused_when_an_applicant_was_just_accepted(): void
    {
        $application = Application::factory()->create();
        $this->justAfterChecking('close', fn () => $this->accepted($application));

        $this->actingAs($application->job->employer)
            ->patch(route('employer.jobs.close', $application->job), ['reason' => 'no_longer_needed'])
            ->assertSessionHas('error');

        $this->assertSame(JobStatus::InProgress, $application->job->refresh()->status);
        $this->assertSame(ApplicationStage::Accepted, $application->refresh()->stage);
    }

    public function test_deleting_the_account_is_refused_when_the_worker_was_just_accepted(): void
    {
        $application = Application::factory()->create();
        $worker = $application->worker;
        $done = false;

        Event::listen(function (TransactionBeginning $event) use ($application, &$done) {
            if (! $done) {
                $done = true;
                $this->accepted($application);
            }
        });

        $this->actingAs($worker)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertTrue($done);
        $this->assertFalse($worker->refresh()->isDeleted());
        $this->assertNotSame(ApplicationStage::Cancelled, $application->refresh()->stage);
    }

    public function test_both_parties_clicking_at_once_completes_the_job(): void
    {
        $application = Application::factory()->started()->create();
        $this->justAfterChecking('view', fn () => DB::table('applications')->where('id', $application->id)->update(['employer_finished_at' => now()]));

        $this->actingAs($application->worker)
            ->post(route('worker.applications.finish', $application))
            ->assertSessionHas('status', 'The job is Completed. You may now submit your feedback.');

        $this->assertSame(ApplicationStage::Completed, $application->refresh()->stage);
        $this->assertSame(JobStatus::Closed, $application->job->refresh()->status);
        Notification::assertSentToTimes($application->worker, JobCompleted::class, 1);
        Notification::assertSentToTimes($application->job->employer, JobCompleted::class, 1);
    }

    public function test_not_finished_is_refused_when_the_task_just_completed_the_job(): void
    {
        $application = Application::factory()->started()->workerFinished()->create();
        $this->justAfterChecking('view', fn () => $this->completedByTheTask($application));

        $this->actingAs($application->job->employer)
            ->patch(route('employer.applications.not-finished', $application), ['reason' => 'work_not_done', 'comment' => 'Please fix the logo.'])
            ->assertSessionHas('error', 'This job is already Completed.');

        $this->assertSame(ApplicationStage::Completed, $application->refresh()->stage);
        $this->assertDatabaseCount('not_finished_answers', 0);
        Notification::assertNothingSent();
    }

    public function test_finish_job_is_refused_when_the_task_just_completed_the_job(): void
    {
        $application = Application::factory()->started()->workerFinished()->create();
        $this->justAfterChecking('view', fn () => $this->completedByTheTask($application));

        $this->actingAs($application->job->employer)
            ->patch(route('employer.applications.finish', $application))
            ->assertSessionHas('error', 'This job is already Completed.');

        $this->assertSame(ApprovalMethod::Automatic, $application->refresh()->approval_method);
        $this->assertNull($application->employer_finished_at);
        Notification::assertNothingSent();
    }

    public function test_the_task_leaves_a_job_alone_that_was_just_marked_not_finished(): void
    {
        $application = Application::factory()->started()->workerFinished()->create();
        $this->travelTo($application->job->end_date->addDays(8));
        $done = false;

        // The task has just read which jobs are due.
        DB::listen(function ($query) use ($application, &$done) {
            if (! $done && str_contains($query->sql, 'worker_finished_at') && str_starts_with($query->sql, 'select')) {
                $done = true;
                DB::table('applications')->where('id', $application->id)->update(['worker_finished_at' => null]);
            }
        });

        $this->artisan('gigs:auto-complete')->expectsOutput('Completed 0 job(s) automatically.')->assertSuccessful();

        $this->assertTrue($done);
        $this->assertSame(ApplicationStage::Accepted, $application->refresh()->stage);
        $this->assertNull($application->worker_finished_at);
        Notification::assertNothingSent();
    }

    public function test_finish_job_clicked_twice_is_recorded_once(): void
    {
        $application = Application::factory()->started()->create();

        $this->actingAs($application->worker)->post(route('worker.applications.finish', $application));
        $this->actingAs($application->worker)->post(route('worker.applications.finish', $application))
            ->assertSessionHas('error', 'You have already clicked Finish job.');

        $this->assertNotNull($application->refresh()->worker_finished_at);
        Notification::assertSentToTimes($application->job->employer, FinishJobClicked::class, 1);
    }

    public function test_files_are_refused_when_the_task_just_completed_the_job(): void
    {
        Storage::fake('local');
        $application = Application::factory()->started()->employerFinished()->create();
        $this->justAfterChecking('view', fn () => $this->completedByTheTask($application));

        $this->actingAs($application->worker)
            ->post(route('worker.applications.files', $application), ['files' => [UploadedFile::fake()->create('poster.pdf', 10, 'application/pdf')]])
            ->assertSessionHas('error', 'This job is already Completed.');

        $this->assertDatabaseCount('submissions', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        Notification::assertNothingSent();
    }

    public function test_cancelling_clicked_twice_sends_one_email(): void
    {
        $application = Application::factory()->accepted()->create();
        $employer = $application->job->employer;

        $this->actingAs($employer)->patch(route('employer.applications.cancel', $application), ['reason' => 'worker_cannot_come'])->assertSessionMissing('error');
        $this->actingAs($employer)->patch(route('employer.applications.cancel', $application), ['reason' => 'worker_cannot_come'])
            ->assertSessionHas('error', 'This job can no longer be cancelled.');

        Notification::assertSentToTimes($application->worker, ApplicationCancelled::class, 1);
    }
}
