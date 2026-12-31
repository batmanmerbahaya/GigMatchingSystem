<?php

namespace Tests\Feature;

use App\Enums\ApplicationStage;
use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use App\Notifications\ApplicationCancelled;
use App\Support\UpNext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * A job closes after its end date when nobody was accepted (UC11), and stops
 * taking applications at that moment even if the scheduler is not running.
 */
class JobEndDateTest extends TestCase
{
    use RefreshDatabase;

    private const ENDED = -1;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    /**
     * A five-day job whose end date is the given number of days from today.
     */
    private function job(int $endsIn, string $title = 'Booth helper'): Job
    {
        return Job::factory()->create([
            'title' => $title,
            'start_date' => today()->addDays($endsIn - 4),
            'end_date' => today()->addDays($endsIn),
        ]);
    }

    public function test_a_job_takes_applications_until_the_end_of_its_end_date(): void
    {
        $job = $this->job(0);
        $worker = User::factory()->gigWorker()->create();

        $this->travelTo(today()->setTime(23, 59));
        $this->actingAs($worker)->get(route('worker.jobs.index'))->assertSee('Booth helper');
        $this->artisan('gigs:close-ended');
        $this->assertSame(JobStatus::Open, $job->refresh()->status);
        $this->actingAs($worker)->post(route('worker.jobs.apply', $job));
        $this->assertDatabaseCount('applications', 1);

        $this->travelTo(today()->addDay());
        $late = User::factory()->gigWorker()->create();
        $this->actingAs($late)->post(route('worker.jobs.apply', $job))
            ->assertRedirect(route('worker.jobs.index'))
            ->assertSessionHas('error', 'This job is no longer open.');
        $this->assertDatabaseCount('applications', 1);
    }

    public function test_an_ended_job_is_out_of_reach_before_the_scheduler_runs(): void
    {
        $job = $this->job(self::ENDED);
        $application = Application::factory()->for($job)->create();
        $worker = User::factory()->gigWorker()->create();

        $this->actingAs($worker)->get(route('worker.jobs.index'))->assertDontSee('Booth helper');
        $this->actingAs($worker)->get(route('worker.jobs.show', $job))->assertForbidden();
        $this->actingAs($job->employer)->patch(route('employer.applications.accept', $application))->assertForbidden();
        $this->actingAs($job->employer)->get(route('employer.jobs.edit', $job))->assertForbidden();
        $this->actingAs($job->employer)->get(route('employer.jobs.show', $job))->assertOk()->assertSee('closes automatically');
        $this->assertTrue(UpNext::for($job->employer)->isEmpty());
        $this->assertTrue($job->employer->can('close', $job));
    }

    public function test_the_task_closes_open_and_hidden_jobs_and_emails_pending_applicants(): void
    {
        $job = $this->job(self::ENDED);
        $hidden = $this->job(self::ENDED);
        $hidden->forceFill(['status' => JobStatus::Hidden])->save();
        $pending = Application::factory()->for($job)->create();
        $withdrawn = Application::factory()->for($job)->create(['stage' => ApplicationStage::Withdrawn, 'ended_at' => now()]);

        $this->artisan('gigs:close-ended')->assertSuccessful();
        $this->artisan('gigs:close-ended')->assertSuccessful();

        $this->assertSame(JobStatus::Closed, $job->refresh()->status);
        $this->assertSame(JobStatus::Closed, $hidden->refresh()->status);
        $this->assertSame(ApplicationStage::Cancelled, $pending->refresh()->stage);
        $this->assertSame(ApplicationStage::Withdrawn, $withdrawn->refresh()->stage);
        Notification::assertSentToTimes($pending->worker, ApplicationCancelled::class, 1);
        Notification::assertSentTo($pending->worker, fn (ApplicationCancelled $email) => $email->reason === ApplicationCancelled::JOB_ENDED);
        Notification::assertNotSentTo($withdrawn->worker, ApplicationCancelled::class);
        $this->assertStringContainsString('has passed', (string) (new ApplicationCancelled($pending, ApplicationCancelled::JOB_ENDED))->toMail($pending->worker)->render());
    }

    public function test_the_task_leaves_jobs_in_progress_and_current_jobs_alone(): void
    {
        $accepted = Application::factory()->accepted()->for($this->job(self::ENDED))->create();
        $current = $this->job(0);

        $this->artisan('gigs:close-ended')->assertSuccessful();

        $this->assertSame(JobStatus::InProgress, $accepted->job->refresh()->status);
        $this->assertSame(ApplicationStage::Accepted, $accepted->refresh()->stage);
        $this->assertSame(JobStatus::Open, $current->refresh()->status);
        Notification::assertNothingSent();
    }
}
