<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Smoke test for the interface: with the demo data loaded, every page of
 * both roles renders, including the job tracker in each seeded stage.
 */
class PageRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_pages_render(): void
    {
        $this->get('/')->assertOk();
        $this->get(route('login'))->assertOk();
        $this->get(route('register'))->assertOk();
    }

    public function test_every_gig_worker_page_renders(): void
    {
        foreach (['worker@example.com', 'worker2@example.com'] as $email) {
            $worker = User::where('email', $email)->firstOrFail();
            $this->actingAs($worker);

            $this->get(route('worker.jobs.index'))->assertOk()->assertSee('Find your next job');
            $this->get(route('worker.jobs.index', ['category' => 'event', 'sort' => 'pay_high']))->assertOk();
            $this->get(route('worker.applications.index'))->assertOk();
            $this->get(route('profile.edit'))->assertOk();

            foreach (['all', 'done', 'ended'] as $show) {
                $this->get(route('worker.history', ['show' => $show]))->assertOk();
            }

            foreach (\App\Models\Job::query()->open()->get() as $job) {
                $this->get(route('worker.jobs.show', $job))->assertOk()->assertSee($job->title);
            }

            foreach ($worker->applications as $application) {
                $this->get(route('applications.show', $application))->assertOk();
            }
        }
    }

    public function test_every_contract_entity_page_renders(): void
    {
        foreach (['employer@example.com', 'employer2@example.com'] as $email) {
            $employer = User::where('email', $email)->firstOrFail();
            $this->actingAs($employer);

            $this->get(route('employer.jobs.index'))->assertOk();
            $this->get(route('employer.jobs.create'))->assertOk();
            $this->get(route('employer.history'))->assertOk();
            $this->get(route('profile.edit'))->assertOk();

            foreach ($employer->jobs as $job) {
                $this->get(route('employer.jobs.show', $job))->assertOk()->assertSee($job->title);
            }

            $contracts = Application::query()
                ->whereIn('job_id', $employer->jobs()->pluck('id'))
                ->get();
            foreach ($contracts as $application) {
                $this->get(route('applications.show', $application))->assertOk();
            }
        }
    }

    public function test_demo_data_has_no_placeholder_text(): void
    {
        $this->assertSame(0, \App\Models\Job::where('description', 'like', 'Demo listing%')->count());
        $this->assertSame(0, User::where('name', 'like', 'Demo %')->count());
        $this->assertSame(0, Application::whereNull('message')->count(), 'Every seeded application has its own message.');

        // The employer sees the worker's real bio and message on the tracker.
        $worker = User::where('email', 'worker@example.com')->firstOrFail();
        $contract = $worker->applications()->where('stage', 'accepted')->firstOrFail();

        $this->actingAs($contract->job->employer)->get(route('applications.show', $contract))
            ->assertOk()
            ->assertSee('Final year student at UiTM Jasin.')
            ->assertSee('I am a graphic design student');
    }

    public function test_history_rating_returns_to_history(): void
    {
        $worker = User::where('email', 'worker@example.com')->firstOrFail();
        $done = $worker->applications()->where('stage', 'completed')->firstOrFail();

        $this->actingAs($worker)
            ->post(route('reviews.store', $done), ['rating' => 5, 'return' => 'history'])
            ->assertRedirect(route('worker.history'));

        $this->assertDatabaseHas('reviews', ['application_id' => $done->id, 'reviewer_id' => $worker->id, 'rating' => 5]);
    }
}
