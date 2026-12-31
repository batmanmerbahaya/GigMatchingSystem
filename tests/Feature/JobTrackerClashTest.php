<?php

namespace Tests\Feature;

use App\Enums\ApplicationStage;
use App\Enums\ApprovalMethod;
use App\Enums\JobStatus;
use App\Enums\SubmissionStatus;
use App\Models\Application;
use App\Models\Submission;
use Closure;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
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

    private function approvedByTheTask(Submission $submission): void
    {
        DB::table('submissions')->where('id', $submission->id)->update(['status' => SubmissionStatus::Approved->value]);
        DB::table('applications')->where('id', $submission->application_id)->update([
            'stage' => ApplicationStage::Completed->value,
            'completed_at' => $submission->submitted_at,
            'approved_at' => now(),
            'approval_method' => ApprovalMethod::Automatic->value,
        ]);
    }

    public function test_withdrawing_is_refused_when_the_worker_was_just_accepted(): void
    {
        $application = Application::factory()->create();
        $this->justAfterChecking('withdraw', fn () => $this->accepted($application));

        $this->actingAs($application->worker)
            ->patch(route('worker.applications.withdraw', $application))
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
            ->patch(route('employer.applications.reject', $application))
            ->assertSessionHas('error');

        $this->assertSame(ApplicationStage::Withdrawn, $application->refresh()->stage);
        Notification::assertNothingSent();
    }

    public function test_closing_is_refused_when_an_applicant_was_just_accepted(): void
    {
        $application = Application::factory()->create();
        $this->justAfterChecking('close', fn () => $this->accepted($application));

        $this->actingAs($application->job->employer)
            ->patch(route('employer.jobs.close', $application->job))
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

    public function test_requesting_changes_is_refused_when_the_task_just_approved_the_work(): void
    {
        $submission = Submission::factory()->create();
        $this->justAfterChecking('respond', fn () => $this->approvedByTheTask($submission));

        $this->actingAs($submission->application->job->employer)
            ->patch(route('employer.submissions.request-changes', $submission), ['comment' => 'Please fix the logo.'])
            ->assertSessionHas('error');

        $this->assertSame(SubmissionStatus::Approved, $submission->refresh()->status);
        $this->assertDatabaseCount('comments', 0);
        Notification::assertNothingSent();
    }

    public function test_approving_is_refused_when_the_task_just_approved_the_work(): void
    {
        $submission = Submission::factory()->create();
        $this->justAfterChecking('respond', fn () => $this->approvedByTheTask($submission));

        $this->actingAs($submission->application->job->employer)
            ->patch(route('employer.submissions.approve', $submission))
            ->assertSessionHas('error');

        $this->assertSame(ApprovalMethod::Automatic, $submission->application->refresh()->approval_method);
        Notification::assertNothingSent();
    }

    public function test_the_task_leaves_work_alone_when_changes_were_just_requested(): void
    {
        $submission = Submission::factory()->create(['submitted_at' => now()->subDays(8)]);
        $done = false;

        // The task has just read which submissions are due.
        DB::listen(function ($query) use ($submission, &$done) {
            if (! $done && str_contains($query->sql, 'submitted_at') && str_starts_with($query->sql, 'select')) {
                $done = true;
                DB::table('submissions')->where('id', $submission->id)
                    ->update(['status' => SubmissionStatus::ChangesRequested->value]);
            }
        });

        $this->artisan('gigs:auto-approve')->assertSuccessful();

        $this->assertTrue($done);
        $this->assertSame(SubmissionStatus::ChangesRequested, $submission->refresh()->status);
        $this->assertSame(ApplicationStage::Accepted, $submission->application->refresh()->stage);
        Notification::assertNothingSent();
    }

    public function test_work_clicked_twice_is_sent_once(): void
    {
        $application = Application::factory()->accepted()->create();
        $this->justAfterChecking('submitWork', fn () => Submission::factory()->for($application)->create());

        $this->actingAs($application->worker)
            ->post(route('worker.submissions.store', $application), ['note' => 'All done.'])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('submissions', 1);
    }
}
