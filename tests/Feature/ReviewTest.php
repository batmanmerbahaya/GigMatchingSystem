<?php

namespace Tests\Feature;

use App\Enums\ApplicationStage;
use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Job;
use App\Models\Review;
use App\Models\User;
use App\Notifications\ReviewWritten;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * When reviews appear, who can read them and what the rating shows
 * (FBK-10 to FBK-23, CAN-05, EML-06).
 */
class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private const TEXT = 'She paid me two weeks late.';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function review(Application $application, User $by, int $rating = 4, ?string $text = null)
    {
        return $this->actingAs($by)->post(route('reviews.store', $application), ['rating' => $rating, 'review_text' => $text]);
    }

    /** A review of this user that everyone can read. */
    private function visibleReview(User $of, int $rating, ApplicationStage $stage = ApplicationStage::Completed): Review
    {
        $application = $of->isGigWorker()
            ? Application::factory()->completed()->for($of, 'worker')->create()
            : Application::factory()->completed()->for(Job::factory()->for($of, 'employer'))->create();
        $application->forceFill(['stage' => $stage])->save();

        $review = new Review(['rating' => $rating]);
        $review->forceFill([
            'application_id' => $application->id,
            'reviewer_id' => $application->otherParty($of)->id,
            'reviewee_id' => $of->id,
            'created_at' => now()->subDays(8),
        ])->save();

        return $review;
    }

    /** FBK-13, FBK-14, EML-06 */
    public function test_the_first_review_stays_hidden_and_the_other_party_is_told_only_the_date(): void
    {
        $this->travelTo(now()->startOfMinute());
        $application = Application::factory()->completed()->create();
        $employer = $application->job->employer;
        $date = now()->addDays(7)->format('j M Y, g:i A');

        $this->review($application, $application->worker, 1, self::TEXT)->assertSessionHasNoErrors();

        Notification::assertSentTo($employer, function (ReviewWritten $mail) use ($employer, $date) {
            $html = (string) $mail->toMail($employer)->render();
            $this->assertStringContainsString($date, $html);
            $this->assertStringNotContainsString(self::TEXT, $html);

            return true;
        });

        $this->actingAs($employer)->get(route('applications.show', $application))
            ->assertSee('has written a review. It appears on '.$date)
            ->assertDontSee(self::TEXT)
            ->assertDontSee('rated you');
        $this->get(route('reviews.index', $employer))->assertOk()->assertSee('No reviews yet')->assertDontSee(self::TEXT);
        $this->assertSame(['average' => null, 'count' => 0], $employer->reviewSummary());

        // The writer can read their own.
        $this->actingAs($application->worker)->get(route('applications.show', $application))->assertSee(self::TEXT);
    }

    /** FBK-11, FBK-13 */
    public function test_both_reviews_appear_when_the_second_is_written(): void
    {
        $application = Application::factory()->completed()->create();
        $employer = $application->job->employer;

        $this->review($application, $application->worker, 1, self::TEXT);
        $this->travel(2)->days();
        $this->review($application, $employer, 2, 'He came late every day.');

        // Only the first review sends an email.
        Notification::assertSentToTimes($employer, ReviewWritten::class, 1);
        Notification::assertNotSentTo($application->worker, ReviewWritten::class);

        // Another Gig Worker reads both sides before applying.
        $this->actingAs(User::factory()->gigWorker()->create())->get(route('reviews.index', $employer))->assertOk()
            ->assertSeeInOrder([$application->job->title, $application->worker->name, self::TEXT, 'He came late every day.']);
        $this->actingAs($employer)->get(route('applications.show', $application))->assertSee(self::TEXT);
        $this->assertSame(1, $application->worker->reviewSummary()['count']);
    }

    /** FBK-12, FBK-13, FBK-20 */
    public function test_a_review_appears_alone_after_seven_days_and_the_other_can_be_added_later(): void
    {
        $this->travelTo(now()->startOfMinute());
        $application = Application::factory()->completed()->create();
        $employer = $application->job->employer;
        $page = route('reviews.index', $employer);
        $this->review($application, $application->worker, 1, self::TEXT);

        $this->travel(7)->days();
        $this->travel(-1)->minutes();
        $this->actingAs($employer)->get($page)->assertDontSee(self::TEXT);

        $this->travel(2)->minutes();
        $this->get($page)->assertSee(self::TEXT)->assertSee($employer->displayName().' has not given their side.');
        $this->get(route('applications.show', $application))->assertSee(self::TEXT)->assertSee('>Submit feedback</button>', false);

        $this->travel(30)->days();
        $this->review($application, $employer, 3, 'My side.')->assertSessionHasNoErrors();
        $this->get($page)->assertSee('My side.')->assertDontSee('has not given their side.');
        Notification::assertNotSentTo($application->worker, ReviewWritten::class);
    }

    /** FBK-16, FBK-22, FBK-23 */
    public function test_the_average_needs_three_ratings(): void
    {
        $employer = User::factory()->contractEntity()->create();
        $job = Job::factory()->for($employer, 'employer')->create();
        $this->actingAs(User::factory()->gigWorker()->create());
        $url = route('worker.jobs.show', $job);

        $this->get($url)->assertSee('<strong>New</strong>', false)->assertDontSee('review)')->assertDontSee('completed');

        $this->visibleReview($employer, 5);
        $this->get($url)->assertSee('<strong>New</strong>', false)->assertSee('(1 review)')->assertSee(route('reviews.index', $employer));

        $this->visibleReview($employer, 4);
        $this->assertSame(['average' => null, 'count' => 2], $employer->reviewSummary());

        $this->visibleReview($employer, 4);
        $this->assertSame(['average' => 4.3, 'count' => 3], $employer->reviewSummary());
        $this->get($url)->assertSee('<strong>4.3</strong> / 5', false)->assertSee('(3 reviews)')->assertDontSee('completed');
    }

    /** CAN-05 */
    public function test_a_cancelled_job_can_be_reviewed_but_its_stars_are_not_counted(): void
    {
        $application = Application::factory()->accepted()->create();
        $worker = $application->worker;
        $employer = $application->job->employer;
        $this->actingAs($employer)->patch(route('employer.applications.cancel', $application), ['reason' => 'no_longer_needed']);

        $this->actingAs($worker)->get(route('applications.show', $application->refresh()))->assertSee('>Submit feedback</button>', false);
        $this->get(route('worker.history'))->assertSee('data-rate=', false);
        $this->review($application, $worker, 1, 'Cancelled one day before.')->assertSessionHasNoErrors();
        $this->review($application, $employer, 5)->assertSessionHasNoErrors();

        foreach (range(1, 2) as $i) {
            $this->visibleReview($employer, 5);
        }
        $this->assertSame(['average' => null, 'count' => 3], $employer->reviewSummary());
        $this->visibleReview($employer, 5);
        $this->assertSame(['average' => 5.0, 'count' => 4], $employer->reviewSummary());

        $this->actingAs($worker)->get(route('reviews.index', $employer))
            ->assertSee('Cancelled one day before.')->assertSee('the stars are not counted in the average');
    }

    public function test_applications_that_never_became_a_job_cannot_be_reviewed(): void
    {
        foreach ([ApplicationStage::Applied, ApplicationStage::Withdrawn, ApplicationStage::Rejected, ApplicationStage::Cancelled] as $stage) {
            $application = Application::factory()->for(Job::factory()->state(['status' => JobStatus::Closed]))->create(['stage' => $stage]);

            $this->review($application, $application->worker)->assertForbidden();
            $this->get(route('applications.show', $application))->assertOk()->assertDontSee('id="feedback"', false);
        }

        $this->assertDatabaseCount('reviews', 0);
    }

    /** FBK-10 */
    public function test_who_can_read_whose_reviews(): void
    {
        $application = Application::factory()->create();
        $worker = $application->worker;
        $employer = $application->job->employer;
        $this->visibleReview($worker, 3);

        // The Contract Entity of the job this Gig Worker applied for, from the applicant list.
        $this->actingAs($employer)->get(route('employer.jobs.show', $application->job))->assertSee(route('reviews.index', $worker));
        $this->get(route('reviews.index', $worker))->assertOk();

        $this->actingAs(User::factory()->contractEntity()->create())->get(route('reviews.index', $worker))->assertForbidden();
        $this->get(route('reviews.index', $employer))->assertForbidden();

        $this->actingAs($worker)->get(route('reviews.index', $worker))->assertOk();
        $this->get(route('reviews.index', $employer))->assertOk();
        $this->actingAs(User::factory()->gigWorker()->create())->get(route('reviews.index', $worker))->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get(route('reviews.index', $employer))->assertRedirect(route('login'));
    }

    /** FBK-17 */
    public function test_the_newest_reviews_come_first(): void
    {
        $employer = User::factory()->contractEntity()->create();
        $old = $this->visibleReview($employer, 1);
        $new = $this->visibleReview($employer, 2);
        $old->forceFill(['created_at' => now()->subDays(20)])->save();
        $old->application->job->update(['title' => 'Older job']);
        $new->application->job->update(['title' => 'Newer job']);

        $this->actingAs($employer)->get(route('reviews.index', $employer))->assertSeeInOrder(['Newer job', 'Older job']);
    }

    public function test_history_does_not_show_a_hidden_rating(): void
    {
        $application = Application::factory()->completed()->create();
        $employer = $application->job->employer;
        $this->review($application, $employer, 1, self::TEXT);

        $this->actingAs($application->worker)->get(route('worker.history'))->assertOk()
            ->assertSee('has written a review. It appears on')
            ->assertDontSee('rated you <', false)
            ->assertDontSee('Job completed');

        $this->review($application, $application->worker);
        $this->get(route('worker.history'))->assertSee($employer->displayName().' rated you');
    }

    public function test_a_contract_entity_can_rate_from_history(): void
    {
        $application = Application::factory()->completed()->create();
        $application->job->forceFill(['status' => JobStatus::Closed])->save();
        $employer = $application->job->employer;
        $worker = $application->worker;
        $this->review($application, $worker, 1, self::TEXT);

        $url = route('reviews.store', $application);
        $this->actingAs($employer)->get(route('employer.history'))->assertOk()
            ->assertSee('data-rate="'.$url.'"', false)->assertSee('data-rate-dialog', false)
            ->assertSee($worker->name.' has written a review. It appears on')
            ->assertDontSee($worker->name.' rated you');

        $this->post($url, ['rating' => 5, 'return' => 'history'])->assertRedirect(route('employer.history'));
        $this->get(route('employer.history'))
            ->assertDontSee('data-rate="', false)
            ->assertSee('You rated '.$worker->name)
            ->assertSee($worker->name.' rated you');
    }

    public function test_history_has_no_rate_button_for_a_job_without_a_gig_worker(): void
    {
        $job = Job::factory()->create(['status' => JobStatus::Closed]);

        $this->actingAs($job->employer)->get(route('employer.history'))->assertOk()
            ->assertSee('No Gig Worker hired')->assertDontSee('data-rate="', false);
    }

    /** HIS-01, HIS-02 */
    public function test_both_history_pages_have_the_same_layout_and_filters(): void
    {
        $application = Application::factory()->completed()->create(['completed_at' => '2026-10-05 10:00']);
        $employer = $application->job->employer;
        $application->job->forceFill(['title' => 'Finished job', 'status' => JobStatus::Closed])->save();

        $closed = Job::factory()->for($employer, 'employer')->create(['title' => 'Unfilled job']);
        $this->actingAs($employer)->patch(route('employer.jobs.close', $closed), ['reason' => 'no_longer_needed'])->assertSessionHasNoErrors();

        $columns = ['Your rating', 'Ended early', 'All', 'Completed', 'Pay', 'Stage', 'Date'];
        $this->actingAs($application->worker)->get(route('worker.history'))->assertSeeInOrder([...$columns, 'October 2026', 'Finished job']);

        $this->actingAs($employer)->get(route('employer.history'))->assertDontSee('Outcome')
            ->assertSeeInOrder([...$columns, 'Unfilled job', 'No Gig Worker hired', 'You closed the job.', 'Reason: No longer needed', 'October 2026', 'Finished job', '5 Oct 2026']);
        $this->get(route('employer.history', ['show' => 'done']))->assertSee('Finished job')->assertDontSee('Unfilled job');
        $this->get(route('employer.history', ['show' => 'ended']))->assertSee('Unfilled job')->assertDontSee('Finished job')->assertSee('<b>1</b>', false);
    }
}
