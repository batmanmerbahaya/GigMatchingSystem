<?php

namespace Tests\Feature;

use App\Enums\Reason;
use App\Enums\Turn;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use App\Support\ComingUp;
use App\Support\JobTracker;
use App\Support\NextStep;
use App\Support\UpNext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Whose turn is it (NXT-01 to NXT-05): every page says the same about a job.
 */
class NextStepTest extends TestCase
{
    use RefreshDatabase;

    private User $ali;

    private User $aisyah;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->ali = User::factory()->gigWorker()->create(['name' => 'Ali Ahmad']);
        $this->aisyah = User::factory()->contractEntity()->create(['name' => 'Aisyah Rahman']);
    }

    private function job(int $from, int $to): Job
    {
        return Job::factory()->for($this->aisyah, 'employer')->create([
            'start_date' => today()->addDays($from),
            'end_date' => today()->addDays($to),
        ]);
    }

    private function application(int $from, int $to, bool $accepted = true): Application
    {
        $factory = Application::factory()->for($this->job($from, $to))->for($this->ali, 'worker');

        return ($accepted ? $factory->accepted() : $factory)->create();
    }

    /** The turn, and Coming up, for the Gig Worker and for the Contract Entity. */
    private function assertTurns(Application $application, array $worker, array $owner): void
    {
        $application = $application->fresh();
        $posting = Job::query()->withWaitingCount()->findOrFail($application->job_id);

        $this->assertSame($worker[0], NextStep::forApplication($application, $this->ali)->turn);
        $this->assertSame($owner[0], NextStep::forApplication($application, $this->aisyah)->turn);
        $this->assertSame($owner[0], NextStep::forPosting($posting, $this->aisyah)->turn);
        $this->assertSame($worker[1], ComingUp::for($this->ali)->first()['note'] ?? null);
        $this->assertSame($owner[1], ComingUp::for($this->aisyah)->first()['note'] ?? null);

        // Orange in Coming up only when it is this person's turn.
        $this->assertSame(in_array($worker[0], [Turn::Respond, Turn::NotFinished], true), ComingUp::for($this->ali)->first()['needs'] ?? false);
        $this->assertSame(in_array($owner[0], [Turn::Respond, Turn::Decision], true), ComingUp::for($this->aisyah)->first()['needs'] ?? false);
    }

    public function test_an_application_waits_for_the_contract_entity(): void
    {
        $this->assertTurns($this->application(2, 3, accepted: false), [Turn::Decision, 'Pending decision'], [Turn::Decision, '1 applicant pending']);
    }

    public function test_an_accepted_job_before_and_after_its_start_date(): void
    {
        $application = $this->application(2, 3);
        $with = 'In progress with Ali Ahmad';

        $this->assertTurns($application, [Turn::NotStarted, 'In progress'], [Turn::NotStarted, $with]);
        $this->travel(2)->days();
        $this->assertTurns($application, [Turn::InProgress, 'In progress'], [Turn::InProgress, $with]);
    }

    public function test_the_party_who_has_not_clicked_finish_job_is_asked_to_respond(): void
    {
        $application = $this->application(-1, 2);

        JobTracker::finishAsWorker($application);
        $this->assertTurns($application, [Turn::AwaitingResponse, 'Awaiting response'], [Turn::Respond, 'Please respond']);
        $this->assertSame('Respond', UpNext::for($this->aisyah)[0]['button']);
        $this->actingAs($this->aisyah)->get(route('employer.jobs.index'))->assertSee('post needs', false)->assertSee('clicked Finish job');

        JobTracker::notFinished($application->fresh(), Reason::PartlyDone);
        $this->assertTurns($application, [Turn::NotFinished, 'Not finished'], [Turn::InProgress, 'In progress with Ali Ahmad']);
        $this->actingAs($this->ali)->get(route('applications.show', $application))->assertOk()->assertSee('has answered Not finished');

        JobTracker::finishAsEmployer($application->fresh());
        $this->assertTurns($application, [Turn::Respond, 'Please respond'], [Turn::AwaitingResponse, 'Awaiting response']);
        $this->actingAs($this->ali)->get(route('worker.applications.index'))->assertSeeInOrder(['<b>1</b>', 'Awaiting your response'], false);
        $this->actingAs($this->aisyah)->get(route('employer.jobs.index'))->assertSee('has not responded yet')->assertDontSee('post needs', false);

        JobTracker::finishAsWorker($application->fresh());
        $this->assertTurns($application, [Turn::Completed, null], [Turn::Completed, null]);
    }

    public function test_nobody_is_asked_to_act_after_the_end_date_when_no_applicant_was_accepted(): void
    {
        $application = $this->application(-3, -1, accepted: false);
        $ended = 'The end date has passed and no applicant was accepted. Your application will be cancelled automatically.';

        $this->assertTurns($application, [Turn::EndDatePassed, null], [Turn::EndDatePassed, null]);
        $this->assertTrue(UpNext::for($this->ali)->isEmpty());
        $this->assertTrue(UpNext::for($this->aisyah)->isEmpty());

        $this->actingAs($this->aisyah)->get(route('employer.jobs.index'))
            ->assertSee('End date passed')->assertDontSee('1 pending')->assertDontSee('post needs', false);
        $this->get(route('applications.show', $application))->assertSee('can no longer be accepted');

        // The Gig Worker can still withdraw until the job is closed.
        $this->actingAs($this->ali)->get(route('worker.applications.index'))
            ->assertSee($ended)->assertDontSee('Awaiting a decision')->assertSee('Withdraw');
        $this->get(route('applications.show', $application))
            ->assertSee($ended)->assertDontSee('decision. You may withdraw')->assertSee('Withdraw application');
    }

    public function test_an_application_that_ended_early_needs_nobody(): void
    {
        $application = $this->application(2, 3, accepted: false);
        JobTracker::withdraw($application, Reason::TooFar);

        foreach ([$this->ali, $this->aisyah] as $party) {
            $next = NextStep::forApplication($application->fresh(), $party);
            $this->assertSame(Turn::Ended, $next->turn);
            $this->assertFalse($next->needsViewer());
        }
    }
}
