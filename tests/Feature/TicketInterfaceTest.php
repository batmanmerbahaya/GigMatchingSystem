<?php

namespace Tests\Feature;

use App\Enums\PayType;
use App\Enums\Reason;
use App\Models\Application;
use App\Models\Job;
use App\Models\Submission;
use App\Models\User;
use App\Support\ComingUp;
use App\Support\DayPart;
use App\Support\UpNext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The ticket interface: the green stub (UpNext), Coming up, the time of day,
 * the Find Jobs count the search panels ask for, and the Log in / Sign up
 * ticket that sends its form itself (JSON) before it tears.
 */
class TicketInterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_time_of_day_follows_malaysias_clock(): void
    {
        $at = fn (string $time) => Carbon::parse("2026-12-02 {$time}", 'Asia/Kuala_Lumpur');

        $this->assertSame('night', DayPart::current($at('06:59')));
        $this->assertSame('day', DayPart::current($at('07:00')));
        $this->assertSame('day', DayPart::current($at('17:29')));
        $this->assertSame('evening', DayPart::current($at('17:30')));
        $this->assertSame('evening', DayPart::current($at('19:29')));
        $this->assertSame('night', DayPart::current($at('19:30')));

        $this->assertSame('Good morning', DayPart::greeting($at('05:00')));
        $this->assertSame('Good afternoon', DayPart::greeting($at('12:00')));
        $this->assertSame('Good evening', DayPart::greeting($at('18:00')));
        $this->assertSame('Good evening', DayPart::greeting($at('04:59')));
    }

    public function test_the_stub_puts_what_needs_the_worker_first(): void
    {
        $worker = User::factory()->gigWorker()->create();
        $waiting = Application::factory()->for($worker, 'worker')->create();
        $done = Application::factory()->for($worker, 'worker')->completed()->create();

        $items = UpNext::for($worker);

        $this->assertCount(2, $items);
        $this->assertSame('Submit feedback', $items[0]['button']);
        $this->assertTrue($items[0]['needs']);
        $this->assertStringEndsWith(route('applications.show', $done, false).'#feedback', $items[0]['url']);
        $this->assertFalse($items[1]['needs']);
        $this->assertSame($waiting->job->title, $items[1]['title']);
    }

    public function test_the_stub_tells_the_contract_entity_about_applicants(): void
    {
        $employer = User::factory()->contractEntity()->create();
        $job = Job::factory()->for($employer, 'employer')->create();
        Application::factory()->count(2)->for($job)->create();

        $items = UpNext::for($employer);

        $this->assertCount(1, $items);
        $this->assertSame('Review applicants', $items[0]['button']);
        $this->assertStringContainsString('2 Gig Workers have applied', $items[0]['text']);
    }

    public function test_the_stub_asks_unverified_accounts_to_verify_first(): void
    {
        $worker = User::factory()->gigWorker()->unverified()->create();
        Application::factory()->for($worker, 'worker')->completed()->create();

        $this->assertTrue(UpNext::for($worker)->isEmpty());
        $this->actingAs($worker)->get(route('worker.jobs.index'))
            ->assertOk()
            ->assertSee('Please open the verification link sent to your email address')
            ->assertSee('Resend link');
    }

    public function test_one_job_leads_back_to_the_list_it_is_on(): void
    {
        $going = Application::factory()->started()->create();
        $over = Application::factory()->completed()->create();

        foreach ([[$going, 'worker.applications.index', 'employer.jobs.index'], [$over, 'worker.history', 'employer.history']] as [$application, $workerList, $ownerList]) {
            $tracker = route('applications.show', $application);
            $link = fn (string $list) => '<a href="'.route($list).'" class="back-link"';

            $this->actingAs($application->worker)->get($tracker)->assertSee($link($workerList), false);
            $this->actingAs($application->job->employer)->get($tracker)->assertSee($link($ownerList), false);
            $this->get(route('employer.jobs.show', $application->job))->assertSee($link($ownerList), false);
        }
    }

    public function test_the_menu_marks_the_list_one_job_is_on(): void
    {
        $going = Application::factory()->started()->create();
        $over = Application::factory()->completed()->create();

        foreach ([[$going, 'worker.applications.index', 'employer.jobs.index'], [$over, 'worker.history', 'employer.history']] as [$application, $workerList, $ownerList]) {
            $tracker = route('applications.show', $application);

            foreach ([[$application->worker, $tracker, $workerList], [$application->job->employer, $tracker, $ownerList], [$application->job->employer, route('employer.jobs.show', $application->job), $ownerList]] as [$user, $page, $list]) {
                $html = $this->actingAs($user)->get($page)->assertOk()->getContent();
                // Once in the top menu and once in the bottom bar, and nothing else is marked.
                $this->assertSame(2, substr_count($html, 'aria-current="page"'));
                $this->assertSame(2, preg_match_all('/<a href="'.preg_quote(route($list), '/').'"\s+class="on"\s+aria-current="page"/', $html));
            }
        }
    }

    public function test_a_completed_job_shows_no_empty_boxes(): void
    {
        $bare = Application::factory()->completed()->create();
        $full = Application::factory()->completed()->create();
        Submission::factory()->for($full)->create();
        $full->notFinishedAnswers()->create(['reason' => Reason::Other, 'note' => 'Use the new logo.']);
        $going = Application::factory()->started()->create();

        foreach (['worker', 'employer'] as $party) {
            $see = fn (Application $application) => $this->actingAs($party === 'worker' ? $application->worker : $application->job->employer)
                ->get(route('applications.show', $application))->assertOk();

            $see($bare)->assertDontSee('id="files"', false)->assertDontSee('id="work"', false)->assertSee('id="feedback"', false);
            $see($full)->assertSee('submitted for this job.')->assertSee('Use the new logo.')
                ->assertDontSee('Share a draft')->assertDontSee('do not have to respond');
            $see($going)->assertSee('id="files"', false)->assertSee('id="work"', false);
        }
    }

    public function test_a_job_that_has_not_started_says_so_once(): void
    {
        $job = Job::factory()->create(['start_date' => today()->addDays(3), 'end_date' => today()->addDays(4)]);
        $application = Application::factory()->for($job)->accepted()->create();
        $tracker = route('applications.show', $application);
        $starts = 'The job starts on '.$job->start_date->format('j M Y').'.';

        foreach ([[$application->worker, 'you may submit files'], [$job->employer, 'the Gig Worker may submit files']] as [$party, $words]) {
            $this->actingAs($party)->get($tracker)->assertOk()->assertSee($starts)->assertSee($words)
                ->assertDontSee('id="files"', false)->assertDontSee('id="work"', false);
        }

        $this->travelTo($job->start_date->copy()->addHours(9));
        $this->actingAs($application->worker)->get($tracker)->assertSee('id="files"', false)->assertSee('id="work"', false);
    }

    public function test_the_tracker_shows_only_the_other_party(): void
    {
        $worker = User::factory()->gigWorker()->create(['phone_number' => '018-3334444']);
        $application = Application::factory()->for($worker, 'worker')->started()->create();
        $employer = $application->job->employer;
        $employer->update(['phone_number' => '017-1112222']);

        foreach ([[$worker, '017-1112222', '018-3334444'], [$employer, '018-3334444', '017-1112222']] as [$viewer, $theirs, $own]) {
            $this->actingAs($viewer)->get(route('applications.show', $application))->assertOk()
                ->assertSee($theirs)->assertDontSee($own)->assertSee('can also see your phone number.');
        }
    }

    public function test_post_a_job_asks_before_typed_details_are_lost(): void
    {
        $employer = User::factory()->contractEntity()->create();
        $job = Job::factory()->for($employer, 'employer')->create();

        foreach ([route('employer.jobs.create'), route('employer.jobs.edit', $job)] as $url) {
            $this->actingAs($employer)->get($url)->assertOk()->assertSee('data-guard', false)->assertDontSee('data-unsaved', false);
        }

        $this->from(route('employer.jobs.create'))->followingRedirects()
            ->post(route('employer.jobs.store'), ['title' => 'Cafe helper'])->assertSee('data-unsaved', false);
    }

    public function test_an_unverified_worker_can_resend_the_link_beside_apply(): void
    {
        $worker = User::factory()->gigWorker()->unverified()->create();

        $this->actingAs($worker)->openPanel(Job::factory()->create())->assertOk()
            ->assertSeeInOrder(['Verify your email address to apply for this job.', route('verification.send'), 'Resend link'], false);
    }

    public function test_applicants_are_shown_ten_at_a_time(): void
    {
        $job = Job::factory()->create();
        Application::factory()->count(11)->for($job)->create(['message' => 'Short message.', 'applied_at' => now()->subDay()]);
        $last = Application::factory()->for($job)->create(['message' => str_repeat('I can work on both days. ', 20), 'applied_at' => now()]);
        $page = fn (string $query = '') => $this->actingAs($job->employer)->get(route('employer.jobs.show', $job).$query)->assertOk();

        $page()->assertSee('<span class="section-count">12</span>', false)->assertDontSee($last->worker->name)->assertDontSee('Read more');
        $page('?page=2')->assertSee($last->worker->name)->assertSee('Read more');

        // The accepted applicant is named on every page of the list.
        $this->patch(route('employer.applications.accept', $last));
        $page()->assertSee('You accepted <strong>'.e($last->worker->name).'</strong>', false);
    }

    public function test_a_long_amount_is_smaller_on_find_jobs(): void
    {
        $worker = User::factory()->gigWorker()->create();
        $job = Job::factory()->create(['pay_rate' => 9999]);
        $this->actingAs($worker)->get('/worker/jobs')->assertSee('RM 9,999')->assertDontSee('gc-pay is-long');

        $job->update(['pay_rate' => 999999.99]);
        $this->get('/worker/jobs')->assertSee('RM 999,999.99')->assertSee('gc-pay is-long');
    }

    public function test_the_30_day_rule_is_above_both_dates(): void
    {
        $this->actingAs(User::factory()->contractEntity()->create())->get(route('employer.jobs.create'))->assertOk()
            ->assertSeeInOrder(['A job can last at most', 'id="start_date"', 'id="end_date"'], false);
    }

    public function test_the_stub_takes_the_full_width_when_nothing_is_coming_up(): void
    {
        $worker = User::factory()->gigWorker()->create();
        $employer = User::factory()->contractEntity()->create();
        $pages = [[$worker, route('worker.jobs.index')], [$employer, route('employer.jobs.index')]];

        foreach ($pages as [$user, $url]) {
            $this->actingAs($user)->get($url)->assertSee('<div class="yours">', false)->assertDontSee('aria-label="Coming up"', false);
        }

        foreach (Job::factory()->count(3)->for($employer, 'employer')->create() as $job) {
            Application::factory()->for($job)->for($worker, 'worker')->create();
        }

        foreach ($pages as [$user, $url]) {
            $this->actingAs($user)->get($url)->assertSee('<div class="yours has-coming">', false)->assertSee('The next 2 of 3');
        }
    }

    public function test_coming_up_lists_the_next_jobs_soonest_first(): void
    {
        $worker = User::factory()->gigWorker()->create();
        $later = Application::factory()->for($worker, 'worker')->accepted()
            ->for(Job::factory()->state(['start_date' => today()->addDays(9), 'end_date' => today()->addDays(10)]))->create();
        $sooner = Application::factory()->for($worker, 'worker')
            ->for(Job::factory()->state(['start_date' => today()->addDay(), 'end_date' => today()->addDays(2)]))->create();
        Application::factory()->for($worker, 'worker')->accepted()
            ->for(Job::factory()->state(['start_date' => today()->subDays(5), 'end_date' => today()->subDays(3)]))->create();

        $items = ComingUp::for($worker);

        $this->assertSame([$sooner->job_id, $later->job_id], $items->pluck('job.id')->all());
        $this->assertFalse($items[0]['sure']);
        $this->assertSame('Pending decision', $items[0]['note']);
        $this->assertStringStartsWith('Tomorrow', $items[0]['when']);
        $this->assertTrue($items[1]['sure']);
    }

    public function test_find_jobs_tells_the_panels_how_many_gigs_match(): void
    {
        $worker = User::factory()->gigWorker()->create();
        Job::factory()->create(['pay_type' => PayType::Hourly, 'pay_rate' => 12]);
        Job::factory()->create(['pay_type' => PayType::Hourly, 'pay_rate' => 20]);
        Job::factory()->create(['pay_type' => PayType::Daily, 'pay_rate' => 150]);

        $this->actingAs($worker)->getJson(route('worker.jobs.index', ['peek' => 1]))
            ->assertOk()
            ->assertExactJson(['total' => 3, 'pay' => null]);

        $this->actingAs($worker)->getJson(route('worker.jobs.index', ['pay_type' => 'hourly', 'pay_min' => 15]))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('pay.amounts', [12, 20]);
    }

    public function test_find_jobs_shows_nine_jobs_a_page_as_tickets(): void
    {
        $worker = User::factory()->gigWorker()->create();
        Job::factory()->count(10)->create();

        $page = $this->actingAs($worker)->get(route('worker.jobs.index'))->assertOk()->getContent();

        $this->assertSame(9, substr_count($page, 'data-job-card'));
        $this->assertStringContainsString('id="find-panels"', $page);
    }

    public function test_the_ticket_logs_in_without_leaving_the_page_first(): void
    {
        $worker = User::factory()->gigWorker()->create();

        $this->postJson('/login', ['email' => $worker->email, 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this->assertGuest();

        $this->postJson('/login', ['email' => $worker->email, 'password' => 'password'])
            ->assertOk()
            ->assertExactJson(['redirect' => route('dashboard')]);
        $this->assertAuthenticatedAs($worker);
    }

    public function test_the_ticket_goes_back_to_the_page_that_was_asked_for(): void
    {
        $worker = User::factory()->gigWorker()->create();

        $this->get(route('worker.applications.index'))->assertRedirect(route('login'));
        $this->postJson('/login', ['email' => $worker->email, 'password' => 'password'])
            ->assertExactJson(['redirect' => route('worker.applications.index')]);
    }

    public function test_too_many_wrong_passwords_are_stopped(): void
    {
        $worker = User::factory()->gigWorker()->create();

        foreach (range(1, 5) as $try) {
            $this->postJson('/login', ['email' => $worker->email, 'password' => 'wrong-password'])->assertUnprocessable();
        }

        $this->postJson('/login', ['email' => $worker->email, 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', fn (string $message) => str_contains($message, 'Too many login attempts'));
        $this->assertGuest();
    }

    public function test_the_ticket_signs_up_and_a_used_email_is_explained(): void
    {
        Notification::fake();
        $form = [
            'role' => 'gig_worker',
            'name' => 'Aina Test',
            'email' => 'aina@test.com',
            'phone_number' => '012-3456789',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ];

        $this->postJson('/register', $form)->assertOk()->assertExactJson(['redirect' => route('dashboard')]);
        $this->assertAuthenticated();

        auth()->logout();
        $this->postJson('/register', $form)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_log_in_and_sign_up_are_the_two_sides_of_one_ticket(): void
    {
        $login = $this->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('data-face="login"', $login);
        $this->assertStringContainsString('data-face="signup"', $login);
        $this->assertMatchesRegularExpression('/class="gate-face is-active" data-face="login"/', $login);
        $this->assertMatchesRegularExpression('/data-face="signup"[^>]*hidden/', $login);

        $this->get('/register')->assertOk()->assertSee('Create your account.');
    }

    public function test_sign_up_opens_on_the_step_with_the_mistake(): void
    {
        $this->from('/register')->post('/register', [
            'role' => 'gig_worker',
            'name' => 'Aina Test',
            'email' => 'not an email',
            'phone_number' => '012-3456789',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertRedirect('/register');

        $page = $this->get('/register')->getContent();
        $this->assertStringContainsString('data-step="2"', $page);
        $this->assertStringContainsString('value="Aina Test"', $page);
        // The other side of the ticket never shows the sign up's input or errors.
        $this->assertSame(1, substr_count($page, 'value="not an email"'));
    }

    public function test_the_homepage_shows_how_it_works_for_both_roles_with_nothing_to_choose(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-time="'.DayPart::current().'"', false)
            ->assertSeeInOrder(['Post and find', 'Apply and choose', 'Complete the work', 'Pay and rate'])
            ->assertSee('Ready to get started?')
            // A visitor only reads this page: no role buttons, so the use cases need no Unregistered User actor.
            ->assertDontSee('how-switch', false)
            ->assertDontSee('name="how"', false);
    }

    public function test_the_account_menu_and_the_bottom_bar_show_the_pages_of_the_role(): void
    {
        $worker = User::factory()->gigWorker()->create(['name' => 'Nurul Aina']);
        $page = $this->actingAs($worker)->get(route('worker.applications.index'))->assertOk();

        $page->assertSee('Manage your profile')->assertSee('Your details and password')->assertSee('Log out')
            ->assertDontSee('data-menu-toggle', false);
        $bar = Str::between($page->getContent(), 'data-bottom-nav>', '</nav>');
        $this->assertSame(['Find Jobs', 'Applications', 'History'], array_map('trim', array_map('strip_tags', explode('</a>', trim(Str::beforeLast($bar, '</a>'))))));
        $this->assertMatchesRegularExpression('/class="on"\s+aria-current="page"[^>]*>\s*<svg[^>]*>.*?<\/svg>\s*<span>Applications<\/span>/s', $bar);

        auth()->logout();
        $employer = User::factory()->contractEntity()->create();
        $bar = Str::between($this->actingAs($employer)->get(route('employer.jobs.index'))->getContent(), 'data-bottom-nav>', '</nav>');
        $this->assertStringContainsString('My Postings', $bar);
        $this->assertStringContainsString('Post a Job', $bar);
    }

    public function test_find_jobs_sort_shows_the_choice_and_the_pay_tip(): void
    {
        $worker = User::factory()->gigWorker()->create();
        Job::factory()->create();

        $page = $this->actingAs($worker)->get(route('worker.jobs.index', ['sort' => 'pay_high']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-sort-pick="pay_high"[^>]*aria-checked="true"/', $page);
        $this->assertMatchesRegularExpression('/data-sort-pick="newest"[^>]*aria-checked="false"/', $page);
        $this->assertStringContainsString('<b>Highest pay</b>', $page);
        $this->assertStringContainsString('Per hour, per day and fixed pay are mixed here', $page);
        // Without JavaScript the plain list still works.
        $this->assertMatchesRegularExpression('/<option value="pay_high" selected>/', $page);

        $this->actingAs($worker)->get(route('worker.jobs.index', ['sort' => 'pay_high', 'pay_type' => 'hourly']))
            ->assertOk()->assertDontSee('Per hour, per day and fixed pay are mixed here');
    }

    public function test_the_phone_number_can_be_pressed_to_call(): void
    {
        $application = Application::factory()->started()->create();
        $application->worker->update(['phone_number' => '018-333 4444']);
        $application->job->employer->update(['phone_number' => null]);

        $this->actingAs($application->job->employer)->get(route('applications.show', $application))->assertOk()
            ->assertSee('<a href="tel:0183334444">018-333 4444</a>', false);
        $this->actingAs($application->worker)->get(route('applications.show', $application))->assertOk()
            ->assertSee('Not provided')->assertDontSee('href="tel:', false);
    }

    public function test_the_logo_link_has_a_name_when_its_words_are_hidden(): void
    {
        $name = 'aria-label="'.config('app.name').', home"';

        $this->get(route('home'))->assertOk()->assertSee($name, false);
        $this->actingAs(User::factory()->gigWorker()->create())->get(route('worker.applications.index'))->assertOk()->assertSee($name, false);
    }
}
