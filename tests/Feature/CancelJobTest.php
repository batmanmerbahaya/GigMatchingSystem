<?php

namespace Tests\Feature;

use App\Enums\ApplicationStage;
use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use App\Notifications\ApplicationCancelled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Cancel job (CAN-01, CAN-03) and Post this job again (CAN-04). The reason is
 * in ReasonTest and the reviews (CAN-05) are in ReviewTest.
 */
class CancelJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function cancel(Application $application)
    {
        return $this->actingAs($application->job->employer)->patch(route('employer.applications.cancel', $application), ['reason' => 'worker_cannot_come']);
    }

    public function test_the_contract_entity_can_cancel_an_accepted_job_before_the_start_date(): void
    {
        $application = Application::factory()->accepted()->create();
        $job = $application->job;
        $worker = $application->worker;
        $employer = $job->employer;
        $employer->update(['phone_number' => '017-1112222']);

        $this->actingAs($employer)->get(route('applications.show', $application))->assertSee('Cancel job</button>', false);
        $this->get(route('employer.jobs.show', $job))->assertSee('Cancel job</button>', false);
        $this->actingAs($worker)->get(route('applications.show', $application))->assertDontSee('Cancel job</button>', false)->assertSee('017-1112222');

        $this->cancel($application)->assertRedirect(route('employer.jobs.show', $job))->assertSessionHas('status');

        $this->assertSame(ApplicationStage::Cancelled, $application->refresh()->stage);
        $this->assertNotNull($application->ended_at);
        $this->assertSame(JobStatus::Closed, $job->refresh()->status);
        Notification::assertSentTo($worker, function (ApplicationCancelled $mail) use ($worker, $job) {
            return $mail->toMail($worker)->subject === 'Job cancelled: '.$job->title;
        });

        // PRV-03: the phone numbers are hidden again.
        $this->actingAs($worker)->get(route('applications.show', $application))
            ->assertOk()
            ->assertDontSee('017-1112222')
            ->assertSee('The Contract Entity cancelled the job before its start date.');
        $this->get(route('worker.history'))->assertSee('The Contract Entity cancelled the job before its start date.');
        $this->assertFalse($worker->hasUnfinishedWork());

        $this->actingAs($employer)->get(route('employer.history'))->assertOk()->assertSee($worker->name)->assertDontSee('No Gig Worker hired');
        $this->get(route('employer.jobs.show', $job))->assertOk()->assertDontSee('Cancel job</button>', false);
    }

    public function test_from_the_start_date_finish_job_replaces_cancel_job(): void
    {
        $application = Application::factory()->accepted()->create();
        $employer = $application->job->employer;

        // Never both, on the last day before and on the start date itself.
        $this->travelTo($application->job->start_date->subMinute());
        $this->assertTrue($employer->can('cancel', $application));
        $this->assertFalse($employer->can('finish', $application));

        $this->travelTo($application->job->start_date);
        $this->assertFalse($employer->can('cancel', $application));
        $this->assertTrue($employer->can('finish', $application));

        $this->actingAs($employer)->get(route('applications.show', $application))->assertDontSee('Cancel job</button>', false);
        $this->cancel($application)->assertSessionHas('error', 'A job can be cancelled only before its start date. Please use Finish job.');
        $this->assertSame(ApplicationStage::Accepted, $application->refresh()->stage);
        Notification::assertNothingSent();
    }

    public function test_only_the_owner_can_cancel_and_only_an_accepted_job(): void
    {
        $accepted = Application::factory()->accepted()->create();

        $this->actingAs($accepted->worker)->patch(route('employer.applications.cancel', $accepted))->assertForbidden();
        $this->actingAs(User::factory()->contractEntity()->create())->patch(route('employer.applications.cancel', $accepted))->assertForbidden();
        $this->assertSame(ApplicationStage::Accepted, $accepted->refresh()->stage);

        $applied = Application::factory()->create();
        $this->cancel($applied)->assertSessionHas('error', 'This job can no longer be cancelled.');
        $this->assertSame(ApplicationStage::Applied, $applied->refresh()->stage);
        $this->assertSame(JobStatus::Open, $applied->job->refresh()->status);
    }

    public function test_post_this_job_again_copies_the_details_without_the_dates(): void
    {
        $job = Job::factory()->closed()->create(['title' => 'Event helper', 'start_date' => today()->subDays(9), 'end_date' => today()->subDays(8)]);
        $before = $job->fresh()->getAttributes();

        $page = $this->actingAs($job->employer)->get(route('employer.jobs.repost', $job))->assertOk()
            ->assertSee('Post this job again')
            ->assertSee('value="Event helper"', false)
            ->assertSee($job->description)
            ->assertDontSee($job->start_date->toDateString());
        $this->assertMatchesRegularExpression('/value="'.$job->category->value.'"\s+selected/', $page->getContent());
        $this->assertMatchesRegularExpression('/value="'.$job->location_id.'"\s+selected/', $page->getContent());

        $this->post(route('employer.jobs.store'), [
            ...$job->only('title', 'description', 'location_id', 'pay_rate'),
            'category' => $job->category->value,
            'pay_type' => $job->pay_type->value,
            'start_date' => today()->addDays(3)->toDateString(),
            'end_date' => today()->addDays(4)->toDateString(),
        ])->assertSessionHasNoErrors();

        // A new job, and the old one has not changed.
        $this->assertDatabaseCount('jobs', 2);
        $this->assertSame(JobStatus::Open, Job::latest('id')->first()->status);
        $this->assertSame($before, $job->fresh()->getAttributes());
    }

    public function test_any_of_the_owners_jobs_can_be_posted_again_but_no_one_elses(): void
    {
        $owner = User::factory()->contractEntity()->create();

        foreach (JobStatus::cases() as $status) {
            $job = Job::factory()->for($owner, 'employer')->create(['status' => $status]);
            $this->actingAs($owner)->get(route('employer.jobs.show', $job))->assertSee(route('employer.jobs.repost', $job));
            $this->get(route('employer.jobs.repost', $job))->assertOk();
        }

        $this->actingAs(User::factory()->contractEntity()->create())->get(route('employer.jobs.repost', $job))->assertForbidden();
        $this->actingAs(User::factory()->contractEntity()->unverified()->create())->get(route('employer.jobs.repost', $job))->assertRedirect(route('verification.notice'));
    }
}
