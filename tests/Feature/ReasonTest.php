<?php

namespace Tests\Feature;

use App\Enums\ApplicationStage;
use App\Enums\JobStatus;
use App\Enums\Reason;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use App\Notifications\ApplicationCancelled;
use App\Notifications\ApplicationRejected;
use App\Notifications\GigNotification;
use App\Notifications\NotFinished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The reason for Withdraw, Reject, Close job, Cancel job and Not finished
 * (RSN-01 to RSN-07, CAN-02).
 */
class ReasonTest extends TestCase
{
    use RefreshDatabase;

    private const OWN_WORDS = 'My exam moved to that week.';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function assertEmailSays(User $user, string $class, string ...$texts): void
    {
        Notification::assertSentTo($user, $class, function (GigNotification $mail) use ($user, $texts) {
            $html = html_entity_decode((string) $mail->toMail($user)->render(), ENT_QUOTES);

            foreach ($texts as $text) {
                $this->assertStringContainsString($text, $html);
            }

            return true;
        });
    }

    public function test_every_action_needs_a_reason_from_its_own_list(): void
    {
        $applied = Application::factory()->create();
        $accepted = Application::factory()->accepted()->create();
        $employer = $applied->job->employer;

        // The user, the address and a choice that belongs to another action.
        $actions = [
            [$applied->worker, route('worker.applications.withdraw', $applied), 'no_longer_needed'],
            [$employer, route('employer.applications.reject', $applied), 'too_far'],
            [$employer, route('employer.jobs.close', $applied->job), 'no_reply'],
            [$accepted->job->employer, route('employer.applications.cancel', $accepted), 'found_someone_elsewhere'],
        ];

        foreach ($actions as [$user, $url, $wrong]) {
            $this->actingAs($user);
            $this->patch($url)->assertSessionHasErrors(['reason' => 'Please choose a reason.']);
            $this->patch($url, ['reason' => $wrong])->assertSessionHasErrors('reason');
            $this->patch($url, ['reason' => 'another_accepted'])->assertSessionHasErrors('reason');
            $this->patch($url, ['reason' => 'other', 'reason_note' => '  '])->assertSessionHasErrors(['reason_note' => 'Please write your reason when you choose Other.']);
            $this->patch($url, ['reason' => 'other', 'reason_note' => str_repeat('a', 501)])->assertSessionHasErrors('reason_note');
        }

        $this->assertSame(ApplicationStage::Applied, $applied->refresh()->stage);
        $this->assertSame(JobStatus::Open, $applied->job->refresh()->status);
        $this->assertSame(ApplicationStage::Accepted, $accepted->refresh()->stage);
        Notification::assertNothingSent();
    }

    public function test_withdraw_saves_the_users_own_words_and_both_parties_can_read_them(): void
    {
        $application = Application::factory()->create();
        $worker = $application->worker;

        $this->actingAs($worker)->get(route('worker.applications.index'))
            ->assertSee('Only you and the Contract Entity can read the reason.');
        $this->patch(route('worker.applications.withdraw', $application), ['reason' => 'other', 'reason_note' => self::OWN_WORDS])
            ->assertSessionHasNoErrors();

        $this->assertSame(Reason::Other, $application->refresh()->end_reason);
        $this->assertSame(self::OWN_WORDS, $application->end_note);

        $this->get(route('applications.show', $application))->assertSee(self::OWN_WORDS);
        $this->get(route('worker.history'))->assertSee(self::OWN_WORDS);
        $this->actingAs($application->job->employer)->get(route('employer.jobs.show', $application->job))->assertSee(self::OWN_WORDS);
    }

    public function test_own_words_are_saved_only_for_other(): void
    {
        $application = Application::factory()->create();

        $this->actingAs($application->worker)
            ->patch(route('worker.applications.withdraw', $application), ['reason' => 'too_far', 'reason_note' => self::OWN_WORDS]);

        $this->assertSame(Reason::TooFar, $application->refresh()->end_reason);
        $this->assertNull($application->end_note);
    }

    public function test_the_rejected_applicant_reads_the_reason_but_other_applicants_do_not(): void
    {
        $application = Application::factory()->create();
        $other = Application::factory()->for($application->job)->create();
        $reason = Reason::NotEnoughInformation->label();

        $this->actingAs($application->job->employer)
            ->patch(route('employer.applications.reject', $application), ['reason' => 'not_enough_information']);

        $this->assertEmailSays($application->worker, ApplicationRejected::class, 'Reason: '.$reason);
        $this->actingAs($application->worker)->get(route('applications.show', $application))->assertSee($reason);

        $this->actingAs($other->worker)->get(route('applications.show', $application))->assertForbidden();
        $this->get(route('applications.show', $other))->assertDontSee($reason);
        $this->get(route('worker.jobs.show', $application->job))->assertDontSee($reason);
    }

    public function test_closing_a_job_gives_the_reason_to_the_pending_applicants_only(): void
    {
        $job = Job::factory()->create();
        $pending = Application::factory()->for($job)->create();
        $withdrawn = Application::factory()->for($job)->create(['stage' => ApplicationStage::Withdrawn, 'ended_at' => now()]);

        $this->actingAs($job->employer)
            ->patch(route('employer.jobs.close', $job), ['reason' => 'other', 'reason_note' => 'The [event](https://example.com) was called off.']);

        $this->assertSame(Reason::Other, $job->refresh()->close_reason);
        $this->assertSame(Reason::JobClosed, $pending->refresh()->end_reason);
        $this->assertNull($withdrawn->refresh()->end_reason);

        // Typed text stays plain text in the email.
        $this->assertEmailSays($pending->worker, ApplicationCancelled::class, 'Reason: The [event](https://example.com) was called off.');
        $this->get(route('employer.jobs.show', $job))->assertSee('was called off.');
        $this->actingAs($pending->worker)->get(route('applications.show', $pending))
            ->assertSee('The Contract Entity closed the job.')->assertSee('was called off.');
        $this->get(route('worker.history'))->assertSee('was called off.');
        $this->actingAs($withdrawn->worker)->get(route('applications.show', $withdrawn))->assertDontSee('was called off.');
    }

    public function test_cancel_job_gives_the_reason_to_the_gig_worker(): void
    {
        $application = Application::factory()->accepted()->create();

        $this->actingAs($application->job->employer)
            ->patch(route('employer.applications.cancel', $application), ['reason' => 'both_agreed']);

        $this->assertSame(Reason::BothAgreed, $application->refresh()->end_reason);
        $this->assertNull($application->job->close_reason);
        $this->assertEmailSays($application->worker, ApplicationCancelled::class, 'Reason: Both agreed to stop');
        $this->actingAs($application->worker)->get(route('applications.show', $application))->assertSee('Both agreed to stop');
    }

    public function test_not_finished_needs_a_reason_and_for_other_the_note_is_the_reason(): void
    {
        $application = Application::factory()->started()->workerFinished()->create();
        $submission = $application->submissions()->first();
        $url = route('employer.submissions.not-finished', $submission);

        $this->actingAs($application->job->employer);
        $this->patch($url, ['comment' => 'The last page is blank.'])->assertSessionHasErrors('reason');
        $this->patch($url, ['reason' => 'both_agreed', 'comment' => 'The last page is blank.'])->assertSessionHasErrors('reason');
        $this->patch($url, ['reason' => 'other'])->assertSessionHasErrors('comment')->assertSessionDoesntHaveErrors('reason_note');
        $this->patch($url, ['reason' => 'files_missing', 'comment' => 'The last page is blank.'])->assertSessionHasNoErrors();

        $reason = Reason::FilesMissing->label();
        $this->assertSame(Reason::FilesMissing, $submission->refresh()->return_reason);
        $this->assertEmailSays($application->worker, NotFinished::class, 'Reason: '.$reason, 'Note: The last page is blank.');
        $this->actingAs($application->worker)->get(route('applications.show', $application))->assertSee($reason);

        // Second round, with Other.
        $this->post(route('worker.applications.finish', $application));
        $second = $application->submissions()->latest('id')->first();
        $this->actingAs($application->job->employer)
            ->patch(route('employer.submissions.not-finished', $second), ['reason' => 'other', 'comment' => 'Wrong logo.'])->assertSessionHasNoErrors();
        $this->assertSame(Reason::Other, $second->refresh()->return_reason);
        $this->assertNull($second->returnReasonText());
    }

    public function test_the_system_saves_its_own_cause_when_nobody_is_asked(): void
    {
        // Another applicant was accepted.
        $accepted = Application::factory()->create();
        $rejected = Application::factory()->for($accepted->job)->create();
        $this->actingAs($accepted->job->employer)->patch(route('employer.applications.accept', $accepted));
        $this->assertSame(Reason::AnotherAccepted, $rejected->refresh()->end_reason);
        $this->assertNull($accepted->refresh()->end_reason);
        $this->actingAs($rejected->worker)->get(route('applications.show', $rejected))->assertSee('The Contract Entity accepted another applicant.');

        // The end date passed.
        $ended = Application::factory()->for(Job::factory()->state(['start_date' => today()->subDays(3), 'end_date' => today()->subDay()]))->create();
        $this->artisan('gigs:close-ended');
        $this->assertSame(Reason::EndDatePassed, $ended->refresh()->end_reason);
        $this->assertSame(Reason::EndDatePassed, $ended->job->refresh()->close_reason);

        // Either account was deleted.
        $byEmployer = Application::factory()->create();
        $this->actingAs($byEmployer->job->employer)->delete(route('profile.destroy'), ['password' => 'password']);
        $this->assertSame(Reason::AccountDeleted, $byEmployer->refresh()->end_reason);
        $this->assertSame(Reason::AccountDeleted, $byEmployer->job->refresh()->close_reason);

        $byWorker = Application::factory()->create();
        $this->actingAs($byWorker->worker)->delete(route('profile.destroy'), ['password' => 'password']);
        $this->assertSame(Reason::AccountDeleted, $byWorker->refresh()->end_reason);
        $this->assertSame(JobStatus::Open, $byWorker->job->refresh()->status);
    }

    public function test_records_from_before_reasons_still_open(): void
    {
        $job = Job::factory()->closed()->create();

        foreach ([ApplicationStage::Withdrawn, ApplicationStage::Rejected, ApplicationStage::Cancelled] as $stage) {
            $application = Application::factory()->for($job)->create(['stage' => $stage, 'ended_at' => now()]);

            $this->actingAs($application->worker)->get(route('applications.show', $application))->assertOk()->assertDontSee('Reason:');
            $this->get(route('worker.history'))->assertOk()->assertDontSee('Reason:');
            $this->actingAs($job->employer)->get(route('employer.jobs.show', $job))->assertOk();
        }
    }

    public function test_after_a_mistake_only_the_same_dialog_opens_again(): void
    {
        $job = Job::factory()->create();
        [$first, $second] = Application::factory()->count(2)->for($job)->create();
        $page = route('employer.jobs.show', $job);

        $html = $this->actingAs($job->employer)->from($page)->followingRedirects()
            ->patch(route('employer.applications.reject', $second), ['dialog' => "reject-{$second->id}", 'reason' => 'other', 'reason_note' => ''])
            ->assertOk()->assertSee('Please write your reason when you choose Other.')->getContent();

        $this->assertSame(1, substr_count($html, 'data-reopen'));
        $this->assertMatchesRegularExpression('/id="reject-'.$second->id.'"[^>]*data-reopen/', $html);
        $this->assertStringContainsString('id="reject-'.$first->id.'"', $html);
    }
}
