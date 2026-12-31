<?php

namespace Tests\Feature;

use App\Enums\JobCategory;
use App\Models\Application;
use App\Models\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Finish job and Not finished are the same for every category. Only the hints
 * for the note and files differ between online and in-person jobs.
 */
class WorkWordingTest extends TestCase
{
    use RefreshDatabase;

    private function application(JobCategory $category): Application
    {
        return Application::factory()->accepted()
            ->for(Job::factory()->started()->state(['category' => $category]))
            ->workerFinished()
            ->create();
    }

    public function test_the_buttons_are_the_same_for_every_category(): void
    {
        foreach (JobCategory::cases() as $category) {
            $application = $this->application($category);

            $this->actingAs($application->job->employer)->get(route('applications.show', $application))
                ->assertOk()
                ->assertSee('>Finish job</button>', false)
                ->assertSee('>Not finished</summary>', false);
        }
    }

    public function test_the_hints_follow_the_category(): void
    {
        foreach ([[JobCategory::Event, 'Photos or files'], [JobCategory::DesignDigital, 'Describe the work']] as [$category, $hint]) {
            $application = Application::factory()->accepted()
                ->for(Job::factory()->started()->state(['category' => $category]))
                ->create();

            $this->actingAs($application->worker)->get(route('applications.show', $application))
                ->assertOk()
                ->assertSee($hint)
                ->assertSee('>Finish job</button>', false);
        }
    }
}
