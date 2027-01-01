<?php

namespace Tests\Feature;

use App\Enums\JobCategory;
use App\Enums\PayType;
use App\Models\Application;
use App\Models\Job;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * UC01 Search Job and UC02 View Job Details.
 */
class JobSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $worker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->worker = User::factory()->gigWorker()->create();
    }

    public function test_only_open_jobs_appear_in_search(): void
    {
        Job::factory()->create(['title' => 'Open gig']);
        Job::factory()->closed()->create(['title' => 'Closed gig']);
        Job::factory()->inProgress()->create(['title' => 'Busy gig']);

        $this->actingAs($this->worker)->get('/worker/jobs')
            ->assertOk()
            ->assertSee('Open gig')
            ->assertDontSee('Closed gig')
            ->assertDontSee('Busy gig');
    }

    public function test_keyword_category_location_and_pay_filters(): void
    {
        $jasin = Location::factory()->create(['state' => 'Melaka', 'district' => 'Jasin']);
        $klang = Location::factory()->create(['state' => 'Selangor', 'district' => 'Klang']);

        Job::factory()->create(['title' => 'Barista Jasin', 'category' => JobCategory::FoodAndBeverage, 'location_id' => $jasin->id, 'pay_rate' => 12]);
        Job::factory()->create(['title' => 'Tutor Klang', 'category' => JobCategory::Tutoring, 'location_id' => $klang->id, 'pay_rate' => 200]);

        $this->actingAs($this->worker)->get('/worker/jobs?q=barista')
            ->assertSee('Barista Jasin')->assertDontSee('Tutor Klang');

        $this->actingAs($this->worker)->get('/worker/jobs?category=tutoring')
            ->assertSee('Tutor Klang')->assertDontSee('Barista Jasin');

        $this->actingAs($this->worker)->get('/worker/jobs?state=Melaka')
            ->assertSee('Barista Jasin')->assertDontSee('Tutor Klang');

        $this->actingAs($this->worker)->get('/worker/jobs?location_id='.$klang->id)
            ->assertSee('Tutor Klang')->assertDontSee('Barista Jasin');

        $this->actingAs($this->worker)->get('/worker/jobs?pay_min=100')
            ->assertSee('Tutor Klang')->assertDontSee('Barista Jasin');
    }

    /**
     * The pay slider leaves a box empty when its handle is at the end, so
     * either side of the range can be missing.
     */
    public function test_pay_range_can_be_open_on_either_side(): void
    {
        foreach ([80 => 'Low gig', 150 => 'Middle gig', 300 => 'High gig'] as $pay => $title) {
            Job::factory()->create(['title' => $title, 'pay_rate' => $pay, 'pay_type' => PayType::Daily]);
        }

        // Only a maximum: as a link, and with the empty boxes the form sends.
        foreach (['pay_type=daily&pay_max=150', 'q=&pay_type=daily&pay_min=&pay_max=150&state=&date_from=&date_to='] as $query) {
            $this->actingAs($this->worker)->get('/worker/jobs?'.$query)
                ->assertOk()
                ->assertSessionHasNoErrors()
                ->assertSee('Low gig')->assertSee('Middle gig')->assertDontSee('High gig');
        }

        $this->actingAs($this->worker)->get('/worker/jobs?pay_type=daily&pay_min=150&pay_max=')
            ->assertOk()
            ->assertSee('Middle gig')->assertSee('High gig')->assertDontSee('Low gig');

        $this->actingAs($this->worker)->get('/worker/jobs?pay_type=daily&pay_min=100&pay_max=200')
            ->assertOk()
            ->assertSee('Middle gig')->assertDontSee('Low gig')->assertDontSee('High gig');

        // A minimum of 0 is still a minimum.
        $this->actingAs($this->worker)->get('/worker/jobs?pay_type=daily&pay_min=0&pay_max=150')
            ->assertOk()
            ->assertSee('Low gig')->assertDontSee('High gig');
    }

    public function test_maximum_pay_below_the_minimum_is_rejected(): void
    {
        $this->actingAs($this->worker)
            ->get('/worker/jobs?pay_type=daily&pay_min=200&pay_max=100')
            ->assertSessionHasErrors(['pay_max']);
    }

    public function test_date_facet_matches_jobs_that_overlap_the_range(): void
    {
        Job::factory()->create([
            'title' => 'Next week job',
            'start_date' => now()->addDays(7)->toDateString(),
            'end_date' => now()->addDays(9)->toDateString(),
        ]);
        Job::factory()->create([
            'title' => 'Tomorrow job',
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
        ]);

        $from = now()->addDays(8)->toDateString();
        $to = now()->addDays(12)->toDateString();

        $this->actingAs($this->worker)->get("/worker/jobs?date_from={$from}&date_to={$to}")
            ->assertSee('Next week job')
            ->assertDontSee('Tomorrow job');
    }

    public function test_sort_options(): void
    {
        Job::factory()->create(['title' => 'Cheap job', 'pay_rate' => 10]);
        Job::factory()->create(['title' => 'Rich job', 'pay_rate' => 500]);

        $this->actingAs($this->worker)->get('/worker/jobs?sort=pay_high')
            ->assertSeeInOrder(['Rich job', 'Cheap job']);

        $this->actingAs($this->worker)->get('/worker/jobs?sort=pay_low')
            ->assertSeeInOrder(['Cheap job', 'Rich job']);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->worker)
            ->get('/worker/jobs?sort=ranking&category=nope&pay_min=abc')
            ->assertSessionHasErrors(['sort', 'category', 'pay_min']);
    }

    public function test_job_details_never_show_the_employer_phone(): void
    {
        $job = Job::factory()->create();
        $job->employer->update(['phone_number' => '017-1112222']);

        $this->actingAs($this->worker)->openPanel($job)
            ->assertOk()
            ->assertSee($job->title)
            ->assertDontSee('017-1112222');
    }

    /** UC02: there is no full page. The address of a job opens Find Jobs on the page that lists it. */
    public function test_the_address_of_a_job_opens_it_on_find_jobs(): void
    {
        $old = Job::factory()->create(['created_at' => now()->subDay()]);
        $same = Job::factory()->count(9)->create(['created_at' => now()->subHour()]);
        $this->actingAs($this->worker);

        foreach ([[$same->last(), []], [$same->first(), []], [$old, ['page' => 2]]] as [$job, $page]) {
            $this->get(route('worker.jobs.show', $job))->assertRedirect(route('worker.jobs.index', $page).'#job-'.$job->id);
            $this->get(route('worker.jobs.index', $page))->assertSee('data-job-card="'.$job->id.'"', false)->assertDontSee('Open full page');
        }

        // Only an applicant can still reach a job that is not open, through the job tracker.
        $application = Application::factory()->accepted()->for(Job::factory()->inProgress()->create(['description' => 'Bring a hat.']))->for($this->worker, 'worker')->create();
        $this->get(route('worker.jobs.show', $application->job))->assertRedirect(route('applications.show', $application));
        $this->get(route('applications.show', $application))->assertSeeInOrder(['About this job', 'Bring a hat.'])->assertDontSee('>Job details<', false);
    }

    /** SRC-16 */
    public function test_a_job_that_is_no_longer_open_leads_back_to_find_jobs_with_a_message(): void
    {
        $taken = Job::factory()->inProgress()->create();
        $closed = Job::factory()->closed()->create();

        foreach ([$taken, $closed] as $job) {
            $this->actingAs($this->worker)->get(route('worker.jobs.show', $job))->assertRedirect(route('worker.jobs.index'));
            $this->get(route('worker.jobs.index'))->assertOk()->assertSee('This job is no longer open.')->assertDontSee($job->title);
        }

        // Somebody who applied can still open it.
        $application = Application::factory()->for($closed)->for($this->worker, 'worker')->create();
        $this->openPanel($closed)->assertOk()->assertSee(route('applications.show', $application));

        $this->actingAs($closed->employer)->get(route('worker.jobs.show', $closed))->assertForbidden();
    }

    /** SRC-12, SRC-15 */
    public function test_a_warning_is_shown_when_the_dates_overlap_an_accepted_job(): void
    {
        $dates = fn (int $from, int $to) => ['start_date' => today()->addDays($from), 'end_date' => today()->addDays($to)];
        $mine = Job::factory()->inProgress()->create(['title' => 'Booth helper'] + $dates(5, 8));
        Application::factory()->accepted()->for($mine)->for($this->worker, 'worker')->create();
        // Only applied for, so it does not count.
        Application::factory()->for(Job::factory()->create($dates(20, 22)))->for($this->worker, 'worker')->create();
        $this->actingAs($this->worker);

        foreach ([[3, 5, true], [8, 10, true], [6, 7, true], [2, 12, true], [1, 4, false], [9, 10, false], [20, 22, false]] as [$from, $to, $clash]) {
            $job = Job::factory()->create($dates($from, $to));
            $page = $this->openPanel($job)->assertOk()->assertSee('Apply for this job');
            $clash
                ? $page->assertSeeInOrder(['You already have a job on these dates', 'Booth helper', 'You may still apply.'])
                : $page->assertDontSee('You already have a job on these dates');
            $list = $this->get(route('worker.jobs.index', ['q' => $job->title]));
            $clash ? $list->assertSee('You already have a job on these dates') : $list->assertSee('No schedule conflict');
            $last = $clash ? $job : $last;
        }

        // It is only a warning.
        $this->post(route('worker.jobs.apply', $last))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('applications', ['job_id' => $last->id, 'user_id' => $this->worker->id]);
    }
}
