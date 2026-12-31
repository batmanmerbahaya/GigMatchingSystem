<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Job;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\ApplicationAccepted;
use App\Notifications\JobCompleted;
use App\Support\MailText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * The emails: people's own words stay plain text, a mail server that is down
 * never breaks a page, each completed job gets exactly one payment reminder,
 * and the links in the emails lead somewhere helpful.
 */
class EmailTest extends TestCase
{
    use RefreshDatabase;

    private const TRICK = '[Claim RM500](https://evil.example/claim) ![](https://evil.example/pixel.png) **now** <b>bold</b> & "quotes"';

    /** The emails really sent (rendered), newest last. */
    private function sent(): array
    {
        return app('mail.manager')->mailer()->getSymfonyTransport()->messages()
            ->map(fn ($message) => $message->getOriginalMessage())->all();
    }

    private function breakMail(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2]);
        app('mail.manager')->forgetMailers();
    }

    private function assertPlain(Email $email): void
    {
        $html = $email->getHtmlBody();
        $this->assertStringNotContainsString('href="https://evil.example', $html);
        $this->assertStringNotContainsString('<img src="https://evil.example', $html);
        $this->assertStringNotContainsString('<strong>now</strong>', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
        // Both copies show the words exactly as typed.
        $this->assertStringContainsString('[Claim RM500](https://evil.example/claim)', html_entity_decode(strip_tags($html), ENT_QUOTES));
        $this->assertStringContainsString(self::TRICK, $email->getTextBody());
    }

    public function test_mail_text_keeps_peoples_words_plain(): void
    {
        $line = MailText::line(':name wrote ":title".', ['name' => "Nur 'Ain", 'title' => self::TRICK]);

        $this->assertStringNotContainsString('[', (string) $line);
        $this->assertSame("Nur 'Ain wrote \"".self::TRICK.'".', html_entity_decode((string) $line, ENT_QUOTES));
    }

    public function test_links_and_pictures_typed_by_people_never_work_in_emails(): void
    {
        $employer = User::factory()->contractEntity()->create(['name' => self::TRICK]);
        $worker = User::factory()->gigWorker()->create(['name' => self::TRICK]);
        $job = Job::factory()->for($employer, 'employer')->create(['title' => self::TRICK]);

        $this->actingAs($worker)->post(route('worker.jobs.apply', $job), ['message' => self::TRICK]);
        $application = Application::firstOrFail();
        $this->actingAs($employer)->patch(route('employer.applications.accept', $application));
        $this->actingAs($worker)->post(route('comments.store', $application), ['body' => self::TRICK]);

        $emails = $this->sent();
        $this->assertCount(3, $emails);
        array_map(fn (Email $email) => $this->assertPlain($email), $emails);
        // Subjects are plain text already, so they keep the title as typed.
        $this->assertSame('New application: '.self::TRICK, $emails[0]->getSubject());
    }

    public function test_the_accepted_email_says_when_finish_job_appears(): void
    {
        $application = Application::factory()->accepted()->create();
        $lines = implode(' ', (new ApplicationAccepted($application))->toMail($application->worker)->introLines);

        $this->assertStringContainsString('click Finish job there', $lines);
        $this->assertStringContainsString($application->job->start_date->format('j M Y'), $lines);
    }

    public function test_email_buttons_lead_to_the_right_spot(): void
    {
        $application = Application::factory()->completed()->create();
        $this->assertStringEndsWith('#feedback', (new JobCompleted($application))->toMail($application->worker)->actionUrl);

        $this->actingAs($application->worker)->post(route('comments.store', Application::factory()->accepted()->create(['user_id' => $application->user_id])), ['body' => 'Hello']);
        $this->assertMatchesRegularExpression('/#comment-\d+/', $this->sent()[0]->getTextBody());
    }

    public function test_the_finish_job_emails_say_the_right_thing_to_each_party(): void
    {
        $application = Application::factory()->started()->create();
        $worker = $application->worker;
        $employer = $application->job->employer;

        $this->actingAs($worker)->post(route('worker.applications.finish', $application), ['note' => 'Done.']);
        $this->actingAs($employer)->patch(route('employer.submissions.not-finished', Submission::firstOrFail()), ['reason' => 'work_not_done', 'comment' => self::TRICK]);
        $this->actingAs($employer)->patch(route('employer.applications.finish', $application));
        $this->actingAs($worker)->post(route('worker.applications.finish', $application));

        $emails = $this->sent();
        $this->assertSame(
            [$employer->email, $worker->email, $worker->email, $worker->email, $employer->email],
            array_map(fn (Email $email) => $email->getTo()[0]->getAddress(), $emails),
        );
        $this->assertStringContainsString('Not finished if there is still work to do', $emails[0]->getTextBody());
        $this->assertStringContainsString(self::TRICK, $emails[1]->getTextBody());
        $this->assertStringNotContainsString('href="https://evil.example', $emails[1]->getHtmlBody());
        $this->assertStringContainsString('Please click Finish job as well', $emails[2]->getTextBody());
        $this->assertStringContainsString('Both parties have clicked Finish job', $emails[3]->getTextBody());
        $this->assertStringContainsString('Job completed: ', $emails[4]->getSubject());
    }

    public function test_forgot_password_never_crashes_when_email_is_down(): void
    {
        $user = User::factory()->create();
        $this->breakMail();

        $this->from(route('password.request'))->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasErrors(['email' => 'We could not send the email just now. Please try again in a few minutes.']);
    }

    public function test_resend_link_never_crashes_when_email_is_down(): void
    {
        $user = User::factory()->unverified()->create();
        $this->breakMail();

        $this->actingAs($user)->from(route('worker.jobs.index'))->post(route('verification.send'))
            ->assertRedirect(route('worker.jobs.index'))
            ->assertSessionHas('error');
    }

    public function test_other_actions_carry_on_when_email_is_down(): void
    {
        $application = Application::factory()->create();
        $this->breakMail();

        $this->actingAs($application->job->employer)->patch(route('employer.applications.accept', $application))->assertRedirect();
        $this->assertSame('accepted', $application->fresh()->stage->value);
    }

    public function test_forgot_password_does_not_tell_who_has_an_account(): void
    {
        $user = User::factory()->create();

        $known = $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors()->getSession()->get('status');
        $again = $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors()->getSession()->get('status');
        $unknown = $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertSessionHasNoErrors()->getSession()->get('status');

        $this->assertSame($known, $unknown);
        $this->assertSame($known, $again);
        $this->assertCount(1, $this->sent());
    }

    public function test_a_reminder_that_could_not_be_sent_is_tried_again(): void
    {
        $application = Application::factory()->started()->workerFinished()->create();
        $this->travelTo($application->job->end_date->addDays(6));
        $this->breakMail();
        $this->artisan('gigs:finish-reminders');
        $this->assertNull($application->fresh()->finish_reminded_at);

        config(['mail.default' => 'array']);
        app('mail.manager')->forgetMailers();
        $this->artisan('gigs:finish-reminders');
        $this->assertNotNull($application->fresh()->finish_reminded_at);
        $this->assertSame('Reminder: respond to Finish job for '.$application->job->title, $this->sent()[0]->getSubject());
    }

    public function test_verifying_says_so(): void
    {
        $user = User::factory()->contractEntity()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

        $this->actingAs($user)->get($url)->assertRedirect(route('employer.jobs.index'));
        $this->get(route('employer.jobs.index'))->assertSee('Email verified. You may now post jobs.');
    }

    public function test_an_expired_verify_link_explains_itself(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->travel(2)->hours();

        $this->actingAs($user)->get($url)->assertRedirect($user->homeUrl())->assertSessionHas('error', fn (string $message) => str_contains($message, 'expired'));
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_verify_link_for_another_account_explains_itself(): void
    {
        $owner = User::factory()->unverified()->create();
        $someoneElse = User::factory()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $owner->id, 'hash' => sha1($owner->email)]);

        $this->actingAs($someoneElse)->get($url)->assertRedirect($someoneElse->homeUrl())->assertSessionHas('error', fn (string $message) => str_contains($message, 'another account'));
        $this->assertFalse($owner->fresh()->hasVerifiedEmail());
    }

    public function test_an_old_verify_link_after_changing_email_explains_itself(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $user->forceFill(['email' => 'changed@example.com'])->save();

        $this->actingAs($user)->get($url)->assertRedirect($user->homeUrl())->assertSessionHas('error', fn (string $message) => str_contains($message, 'you have since changed'));
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_too_many_tries_explains_itself(): void
    {
        $user = User::factory()->unverified()->create();
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->post(route('verification.send'));
        }

        $this->actingAs($user)->from(route('worker.jobs.index'))->post(route('verification.send'))
            ->assertRedirect(route('worker.jobs.index'))
            ->assertSessionHas('error', fn (string $message) => Str::startsWith($message, 'Too many attempts.'));
    }

    public function test_the_account_emails_greet_by_name(): void
    {
        $user = User::factory()->unverified()->create(['name' => 'Nur Ain']);
        $this->actingAs($user)->post(route('verification.send'));
        auth()->logout();
        $this->post(route('password.email'), ['email' => $user->email]);

        [$verify, $reset] = $this->sent();
        $this->assertStringContainsString('Dear Nur Ain,', $verify->getTextBody());
        $this->assertStringNotContainsString('create an account', $verify->getTextBody());
        $this->assertStringContainsString('Dear Nur Ain,', $reset->getTextBody());
        $this->assertStringContainsString(url('/reset-password/'), $reset->getTextBody());
    }
}
