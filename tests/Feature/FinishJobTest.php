<?php

namespace Tests\Feature;

use App\Enums\ApplicationStage;
use App\Enums\ApprovalMethod;
use App\Enums\JobStatus;
use App\Enums\SubmissionStatus;
use App\Models\Application;
use App\Models\Job;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\FinishJobClicked;
use App\Notifications\FinishReminder;
use App\Notifications\JobCompleted;
use App\Notifications\NotFinished;
use App\Support\UpNext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Finish job and Not finished (UC06, UC13): both parties click, the
 * reminder and the automatic completion, and the note and files. The rule IDs are in "System rules".
 */
class FinishJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
    }

    private function workerClicks(Application $application, array $data = [])
    {
        return $this->actingAs($application->worker)->post(route('worker.applications.finish', $application), $data);
    }

    private function employerClicks(Application $application)
    {
        return $this->actingAs($application->job->employer)->patch(route('employer.applications.finish', $application));
    }

    private function notFinished(Application $application, string $note = 'The chairs are still outside.')
    {
        return $this->actingAs($application->job->employer)
            ->patch(route('employer.submissions.not-finished', $application->submissions()->latest('id')->first()), ['reason' => 'work_not_done', 'comment' => $note]);
    }

    /** DON-01, DON-10, DON-16 */
    public function test_the_job_is_completed_and_closed_once_both_have_clicked(): void
    {
        foreach (['worker first', 'employer first'] as $order) {
            $this->travelTo(now()->startOfSecond());
            $application = Application::factory()->started()->create();

            $order === 'worker first' ? $this->workerClicks($application) : $this->employerClicks($application);

            $this->assertSame(ApplicationStage::Accepted, $application->refresh()->stage, $order);
            Notification::assertSentTo($order === 'worker first' ? $application->job->employer : $application->worker, FinishJobClicked::class);
            Notification::assertNotSentTo($application->worker, JobCompleted::class);

            $this->travel(2)->hours();
            ($order === 'worker first' ? $this->employerClicks($application) : $this->workerClicks($application))
                ->assertRedirect(route('applications.show', $application))
                ->assertSessionHas('status', 'The job is Completed. You may now submit your feedback.');

            $application->refresh();
            $this->assertSame(ApplicationStage::Completed, $application->stage, $order);
            $this->assertTrue($application->completed_at->equalTo(now()), 'Completed when the second party clicked.');
            $this->assertSame(ApprovalMethod::Manual, $application->approval_method);
            $this->assertSame(JobStatus::Closed, $application->job->refresh()->status);
            $this->assertSame(SubmissionStatus::Approved, $application->submissions->first()->status);

            Notification::assertSentTo($application->worker, JobCompleted::class);
            Notification::assertSentTo($application->job->employer, JobCompleted::class);
        }
    }

    /** DON-12 */
    public function test_finish_job_is_available_from_the_start_date(): void
    {
        $application = Application::factory()->accepted()->create();

        $this->workerClicks($application)->assertSessionHas('error', 'Finish job is available from the start date of the job.');
        $this->employerClicks($application)->assertSessionHas('error');
        $this->assertNull($application->refresh()->worker_finished_at);
        $this->assertNull($application->employer_finished_at);
        $this->get(route('applications.show', $application))->assertOk()->assertDontSee('>Finish job</button>', false);

        $this->travelTo($application->job->start_date);
        $this->get(route('applications.show', $application))->assertOk()->assertSee('>Finish job</button>', false);
        $this->workerClicks($application)->assertSessionMissing('error');
        $this->assertNotNull($application->refresh()->worker_finished_at);
    }

    public function test_only_the_two_parties_can_finish_an_accepted_job(): void
    {
        $application = Application::factory()->started()->workerFinished()->create();
        $submission = $application->submissions->first();

        $this->actingAs(User::factory()->gigWorker()->create())->post(route('worker.applications.finish', $application))->assertForbidden();
        $this->actingAs(User::factory()->contractEntity()->create())->patch(route('employer.applications.finish', $application))->assertForbidden();
        $this->patch(route('employer.submissions.not-finished', $submission), ['reason' => 'work_not_done', 'comment' => 'x'])->assertForbidden();
        $this->actingAs($application->worker)->patch(route('employer.submissions.not-finished', $submission), ['reason' => 'work_not_done', 'comment' => 'x'])->assertForbidden();

        // Somebody who only applied has nothing to finish.
        $applied = Application::factory()->for(Job::factory()->started())->create();
        $this->workerClicks($applied)->assertSessionHas('error');
        $this->assertNull($applied->refresh()->worker_finished_at);

        $this->assertSame(ApplicationStage::Accepted, $application->refresh()->stage);
    }

    /** DON-03 to DON-05 */
    public function test_nobody_is_stopped_from_posting_or_applying_while_a_response_is_awaited(): void
    {
        foreach (['workerFinished', 'employerFinished'] as $clicked) {
            $application = Application::factory()->started()->{$clicked}()->create();
            $employer = $application->job->employer;
            $job = Job::factory()->create();
            $form = ['category' => 'event', 'pay_type' => 'daily'] + Arr::except(Job::factory()->raw(['user_id' => $employer->id, 'location_id' => $application->job->location_id]), ['user_id', 'status']);

            $this->actingAs($employer)->get(route('employer.jobs.create'))->assertOk();
            $this->post(route('employer.jobs.store'), $form)->assertSessionHasNoErrors()->assertSessionMissing('error');
            $this->assertDatabaseHas('jobs', ['user_id' => $employer->id, 'status' => 'open']);

            $this->actingAs($application->worker)->get(route('worker.jobs.show', $job))->assertOk()->assertSee('Apply for this job</button>', false);
            $this->post(route('worker.jobs.apply', $job))->assertSessionMissing('error');
            $this->assertDatabaseHas('applications', ['job_id' => $job->id, 'user_id' => $application->user_id]);

            // The other party is still asked to respond.
            $late = $clicked === 'workerFinished' ? $employer : $application->worker;
            $this->assertSame('Respond', UpNext::for($late)->first()['button']);
            $this->actingAs($late)->get(route('applications.show', $application))->assertSee('has clicked Finish job. Please respond.');
        }
    }

    /** DON-02, DON-07, DON-09, COM-07 */
    public function test_not_finished_stops_the_seven_days_and_can_be_repeated(): void
    {
        $application = Application::factory()->started()->create();

        foreach (range(1, 3) as $round) {
            $this->workerClicks($application)->assertSessionMissing('error');
            $this->notFinished($application, "Round {$round}")->assertRedirect(route('applications.show', $application))->assertSessionMissing('error');

            $application->refresh();
            $this->assertSame(ApplicationStage::Accepted, $application->stage);
            $this->assertNull($application->worker_finished_at);
            $this->assertNull($application->autoCompletesAt());
            $this->assertDatabaseHas('comments', ['application_id' => $application->id, 'body' => "Round {$round}"]);
        }

        Notification::assertSentToTimes($application->worker, NotFinished::class, 3);
        $this->assertSame(3, $application->submissions()->where('status', SubmissionStatus::ChangesRequested->value)->count());
        $this->actingAs($application->worker)->get(route('worker.applications.index'))->assertSee('has answered Not finished');

        // An old page cannot answer a second time.
        $this->notFinished($application)->assertSessionHas('error', 'You have already responded to this.');

        $this->workerClicks($application);
        $this->employerClicks($application);
        $this->assertSame(ApplicationStage::Completed, $application->refresh()->stage);
    }

    /** COM-07 */
    public function test_the_note_is_required_for_not_finished_and_optional_for_finish_job(): void
    {
        $application = Application::factory()->started()->create();

        $this->workerClicks($application)->assertSessionHasNoErrors();
        $this->assertNull($application->submissions()->first()->note);

        $this->notFinished($application, '')->assertSessionHasErrors('comment');
        $this->assertNotNull($application->refresh()->worker_finished_at);
        $this->get(route('applications.show', $application))->assertOk()->assertSee('No note was added.');
    }

    /** DON-06, DON-13 */
    public function test_one_click_completes_the_job_after_seven_days(): void
    {
        foreach (['workerFinished', 'employerFinished'] as $clicked) {
            $this->travelBack();
            $this->travelTo(today()->setTime(12, 0));
            // The job ended two days ago, so the days count from the click.
            $job = Job::factory()->create(['start_date' => today()->subDays(4), 'end_date' => today()->subDays(2)]);
            $application = Application::factory()->accepted()->for($job)->{$clicked}(now())->create();

            $this->travel(7)->days();
            $this->travel(-1)->minutes();
            $this->artisan('gigs:auto-complete')->assertSuccessful();
            $this->assertSame(ApplicationStage::Accepted, $application->refresh()->stage, $clicked);

            $this->travel(1)->minutes();
            $this->artisan('gigs:auto-complete')->assertSuccessful();
            $application->refresh();
            $this->assertSame(ApplicationStage::Completed, $application->stage, $clicked);
            $this->assertSame(ApprovalMethod::Automatic, $application->approval_method);
            $this->assertTrue($application->completed_at->equalTo(now()));
            $this->assertSame(JobStatus::Closed, $job->refresh()->status);
            Notification::assertSentTo($application->worker, JobCompleted::class);
            Notification::assertSentTo($job->employer, JobCompleted::class);

            $this->actingAs($application->worker)->get(route('applications.show', $application))->assertSee('Completed automatically');
        }
    }

    /** DON-06 */
    public function test_the_seven_days_start_from_the_end_date_when_the_click_was_earlier(): void
    {
        $this->travelTo(today()->setTime(12, 0));
        $job = Job::factory()->create(['start_date' => today(), 'end_date' => today()->addDays(5)]);
        $application = Application::factory()->accepted()->for($job)->workerFinished()->create();

        $this->assertTrue($application->autoCompletesAt()->equalTo(today()->addDays(12)));

        $this->travelTo(today()->addDays(12)->subMinute());
        $this->artisan('gigs:auto-complete');
        $this->assertSame(ApplicationStage::Accepted, $application->refresh()->stage);

        $this->travel(1)->minutes();
        $this->artisan('gigs:auto-complete');
        $this->assertSame(ApplicationStage::Completed, $application->refresh()->stage);
    }

    /** EML-02 */
    public function test_the_party_who_has_not_responded_is_reminded_once_after_five_days(): void
    {
        $this->travelTo(today()->setTime(12, 0));
        $ended = Job::factory()->state(['start_date' => today()->subDays(4), 'end_date' => today()->subDays(2)]);
        $toEmployer = Application::factory()->accepted()->for($ended)->workerFinished(now())->create();
        $toWorker = Application::factory()->accepted()->for($ended)->employerFinished(now())->create();
        $untouched = Application::factory()->accepted()->for($ended)->create();
        $longJob = Application::factory()->accepted()->for(Job::factory()->state(['start_date' => today(), 'end_date' => today()->addDays(3)]))->workerFinished(now())->create();

        $this->travel(5)->days();
        $this->artisan('gigs:finish-reminders')->assertSuccessful();
        $this->artisan('gigs:finish-reminders')->assertSuccessful();

        Notification::assertSentToTimes($toEmployer->job->employer, FinishReminder::class, 1);
        Notification::assertNotSentTo($toEmployer->worker, FinishReminder::class);
        Notification::assertSentToTimes($toWorker->worker, FinishReminder::class, 1);
        Notification::assertNotSentTo($toWorker->job->employer, FinishReminder::class);
        Notification::assertNotSentTo([$untouched->worker, $untouched->job->employer, $longJob->job->employer], FinishReminder::class);

        // After Not finished and a new click, the new click gets its own reminder.
        $this->notFinished($toEmployer);
        $this->workerClicks($toEmployer);
        $this->travel(5)->days();
        $this->artisan('gigs:finish-reminders');
        Notification::assertSentToTimes($toEmployer->job->employer, FinishReminder::class, 2);
    }

    /** DEL-08 */
    public function test_a_completed_job_does_not_block_deleting_the_account(): void
    {
        $application = Application::factory()->completed()->create();

        $this->assertFalse($application->worker->hasUnfinishedWork());
        $this->assertFalse($application->job->employer->hasUnfinishedWork());
        $this->assertTrue(Application::factory()->accepted()->create()->worker->hasUnfinishedWork());
    }

    /** FBK-24 */
    public function test_the_home_page_invites_to_review_for_seven_days_or_until_reviewed(): void
    {
        $application = Application::factory()->completed()->create(['completed_at' => now()]);
        $worker = $application->worker;
        $employer = $application->job->employer;

        foreach ([$worker, $employer] as $party) {
            $this->assertSame('Submit feedback', UpNext::for($party)->first()['button']);
        }

        // One party's review does not stop the other's invitation.
        $this->actingAs($worker)->post(route('reviews.store', $application), ['rating' => 5]);
        $this->assertTrue(UpNext::for($worker)->isEmpty());
        $this->assertCount(1, UpNext::for($employer));

        $this->travel(8)->days();
        $this->assertTrue(UpNext::for($employer)->isEmpty());
        $this->actingAs($employer)->post(route('reviews.store', $application), ['rating' => 4])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reviews', 2);
    }

    public function test_the_stub_asks_for_the_response_first(): void
    {
        $application = Application::factory()->started()->workerFinished()->create();
        $employer = $application->job->employer;
        Application::factory()->for(Job::factory()->for($employer, 'employer'))->create();

        $items = UpNext::for($employer);

        $this->assertSame(['Respond', 'Review applicants'], $items->pluck('button')->all());
        $this->assertStringEndsWith('#work', $items[0]['url']);
        $this->assertSame('Open job tracker', UpNext::for($application->worker)->first()['button']);
        $this->actingAs($employer)->get(route('employer.jobs.index'))->assertOk()->assertSee('clicked Finish job');
    }

    /** PAY-08 */
    public function test_confirm_payment_is_gone(): void
    {
        $application = Application::factory()->completed()->create();

        $this->actingAs($application->job->employer)->patch("/employer/applications/{$application->id}/confirm-payment")->assertNotFound();
        $this->get(route('applications.show', $application))->assertOk()->assertDontSee('payment')->assertDontSee('Rated');
    }

    public function test_the_worker_can_add_a_note_and_private_files(): void
    {
        $application = Application::factory()->started()->create();

        $this->workerClicks($application, [
            'note' => 'Poster attached.',
            'files' => [
                UploadedFile::fake()->create('poster.pdf', 500, 'application/pdf'),
                UploadedFile::fake()->create('preview.png', 50, 'image/png'),
            ],
        ])->assertSessionHasNoErrors()->assertRedirect(route('applications.show', $application));

        $submission = Submission::firstOrFail();
        $this->assertSame('Poster attached.', $submission->note);
        $this->assertSame(SubmissionStatus::Pending, $submission->status);
        $this->assertCount(2, $submission->files);

        // Stored on the private disk; only the path is in the database.
        foreach ($submission->files as $file) {
            Storage::disk('local')->assertExists($file->stored_path);
        }

        $file = route('files.download', $submission->files->first());
        $this->actingAs($application->worker)->get($file)->assertOk();
        $this->actingAs($application->job->employer)->get($file)->assertOk();
        $this->actingAs(User::factory()->gigWorker()->create())->get($file)->assertForbidden();
        $this->actingAs(User::factory()->contractEntity()->create())->get($file)->assertForbidden();
    }

    public function test_file_count_size_and_type_are_validated(): void
    {
        $application = Application::factory()->started()->create();

        $six = array_map(fn ($i) => UploadedFile::fake()->create("f{$i}.pdf", 10, 'application/pdf'), range(1, 6));
        $this->workerClicks($application, ['files' => $six])->assertSessionHasErrors('files');
        $this->workerClicks($application, ['files' => [UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')]])->assertSessionHasErrors('files.0');
        $this->workerClicks($application, ['files' => [UploadedFile::fake()->create('tool.exe', 10, 'application/x-msdownload')]])->assertSessionHasErrors('files.0');

        $this->assertDatabaseCount('submissions', 0);
        $this->assertNull($application->refresh()->worker_finished_at);
    }

    public function test_the_tracker_shows_when_the_job_is_completed_automatically(): void
    {
        $application = Application::factory()->started()->workerFinished()->create();

        foreach ([$application->worker, $application->job->employer] as $party) {
            $this->actingAs($party)->get(route('applications.show', $application))
                ->assertOk()
                ->assertSee($application->autoCompletesAt()->format('j M Y, g:i A'));
        }
    }
}
