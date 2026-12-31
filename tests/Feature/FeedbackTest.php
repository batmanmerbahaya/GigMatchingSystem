<?php

namespace Tests\Feature;

use App\Enums\ApplicationStage;
use App\Models\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * UC19 Give Feedback: who can rate, and once only. ReviewTest covers what others see.
 */
class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_feedback_is_only_available_once_the_job_is_completed(): void
    {
        $application = Application::factory()->started()->workerFinished()->create();

        $this->actingAs($application->worker)
            ->post(route('reviews.store', $application), ['rating' => 5])
            ->assertForbidden();
    }

    public function test_each_party_rates_once_and_the_job_stays_completed(): void
    {
        $application = Application::factory()->completed()->create();
        $worker = $application->worker;
        $employer = $application->job->employer;

        $this->actingAs($worker)
            ->post(route('reviews.store', $application), ['rating' => 4, 'review_text' => 'Paid on time.'])
            ->assertSessionHasNoErrors();

        $application->refresh();
        $this->assertSame(ApplicationStage::Completed, $application->stage);

        // Only one rating per party.
        $this->actingAs($worker)->post(route('reviews.store', $application), ['rating' => 1])->assertForbidden();

        // The other party can still rate afterwards.
        $this->actingAs($employer)->post(route('reviews.store', $application), ['rating' => 2])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reviews', ['reviewee_id' => $employer->id, 'rating' => 4]);
        $this->assertDatabaseHas('reviews', ['reviewee_id' => $worker->id, 'rating' => 2]);
    }

    public function test_rating_must_be_between_one_and_five(): void
    {
        $application = Application::factory()->completed()->create();

        $this->actingAs($application->worker)
            ->post(route('reviews.store', $application), ['rating' => 6])
            ->assertSessionHasErrors('rating');
    }
}
