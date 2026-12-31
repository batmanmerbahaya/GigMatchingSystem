<?php

namespace Tests\Feature;

use App\Enums\ApplicationStage;
use App\Enums\ApprovalMethod;
use App\Enums\JobCategory;
use App\Enums\SubmissionStatus;
use App\Models\Application;
use App\Models\Job;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\ApprovalReminder;
use App\Notifications\ChangesRequested;
use App\Notifications\JobCompleted;
use App\Notifications\NewSubmission;
use App\Notifications\PaymentReminder;
use App\Notifications\SubmissionApproved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Work submission and approval (spec section 5): UC06 and UC13, file
 * privacy, the approval reminder and the automatic approval scheduled tasks.
 */
class WorkSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
    }

    public function test_accepted_worker_can_submit_work_with_files(): void
    {
        $application = Application::factory()->accepted()->create();

        $this->actingAs($application->worker)
            ->post(route('worker.submissions.store', $application), [
                'note' => 'Poster draft attached.',
                'files' => [
                    UploadedFile::fake()->create('poster.pdf', 500, 'application/pdf'),
                    UploadedFile::fake()->create('preview.png', 50, 'image/png'),
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('applications.show', $application));

        $submission = Submission::first();
        $this->assertSame(SubmissionStatus::Pending, $submission->status);
        $this->assertCount(2, $submission->files);

        // Stored on the private disk; only the path is in the database.
        foreach ($submission->files as $file) {
            Storage::disk('local')->assertExists($file->stored_path);
        }

        Notification::assertSentTo($application->job->employer, NewSubmission::class);
    }

    public function test_files_are_optional(): void
    {
        $application = Application::factory()->accepted()->create();

        $this->actingAs($application->worker)
            ->post(route('worker.submissions.store', $application), ['note' => 'Cleaning done, see photos in person.'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('submissions', 1);
    }

    public function test_file_count_size_and_type_are_validated(): void
    {
        $application = Application::factory()->accepted()->create();
        $worker = $application->worker;
        $url = route('worker.submissions.store', $application);

        $six = array_map(fn ($i) => UploadedFile::fake()->create("f{$i}.pdf", 10, 'application/pdf'), range(1, 6));
        $this->actingAs($worker)->post($url, ['note' => 'x', 'files' => $six])->assertSessionHasErrors('files');

        $big = UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf');
        $this->actingAs($worker)->post($url, ['note' => 'x', 'files' => [$big]])->assertSessionHasErrors('files.0');

        $exe = UploadedFile::fake()->create('tool.exe', 10, 'application/x-msdownload');
        $this->actingAs($worker)->post($url, ['note' => 'x', 'files' => [$exe]])->assertSessionHasErrors('files.0');

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_work_can_only_be_submitted_after_acceptance_and_one_at_a_time(): void
    {
        $applied = Application::factory()->create();
        $this->actingAs($applied->worker)
            ->post(route('worker.submissions.store', $applied), ['note' => 'Too early'])
            ->assertForbidden();

        $accepted = Application::factory()->accepted()->create();
        Submission::factory()->for($accepted)->create();

        $this->actingAs($accepted->worker)
            ->post(route('worker.submissions.store', $accepted), ['note' => 'Second one'])
            ->assertForbidden();
    }

    public function test_employer_can_approve_a_submission(): void
    {
        $submission = Submission::factory()->create([
            'application_id' => Application::factory()->accepted()->for(Job::factory()->inProgress()->create(['category' => JobCategory::DesignDigital])),
            'submitted_at' => now()->subHours(6)->startOfSecond(),
        ]);
        $application = $submission->application;

        $this->actingAs($application->worker)
            ->patch(route('employer.submissions.approve', $submission))
            ->assertForbidden();

        $this->actingAs($application->job->employer)
            ->patch(route('employer.submissions.approve', $submission))
            ->assertRedirect(route('applications.show', $application))
            ->assertSessionHas('status', 'Submission approved. The job is now Completed. Please confirm payment once the Gig Worker is paid.');

        $this->assertSame(SubmissionStatus::Approved, $submission->refresh()->status);
        $application->refresh();
        $this->assertNotNull($application->approved_at);
        $this->assertSame(ApprovalMethod::Manual, $application->approval_method);
        Notification::assertSentTo($application->worker, SubmissionApproved::class);

        // Approval completes the job, and the work was done when it was submitted.
        $this->assertSame(ApplicationStage::Completed, $application->stage);
        $this->assertTrue($application->completed_at->equalTo($submission->submitted_at));
        $this->assertTrue($application->approved_at->gt($application->completed_at));

        // A completed job takes no more submissions.
        $this->actingAs($application->worker)
            ->post(route('worker.submissions.store', $application), ['note' => 'One more'])
            ->assertForbidden();
    }

    public function test_request_changes_adds_a_comment_and_allows_a_new_submission(): void
    {
        $submission = Submission::factory()->create();
        $application = $submission->application;

        $this->actingAs($application->job->employer)
            ->patch(route('employer.submissions.request-changes', $submission), ['comment' => 'Make the logo bigger.'])
            ->assertRedirect();

        $this->assertSame(SubmissionStatus::ChangesRequested, $submission->refresh()->status);
        $this->assertSame(ApplicationStage::Accepted, $application->refresh()->stage);
        $this->assertDatabaseHas('comments', [
            'application_id' => $application->id,
            'submission_id' => $submission->id,
            'body' => 'Make the logo bigger.',
        ]);
        Notification::assertSentTo($application->worker, ChangesRequested::class);

        $this->actingAs($application->worker)
            ->post(route('worker.submissions.store', $application), ['note' => 'Bigger logo now.'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('submissions', 2);
    }

    public function test_only_the_two_parties_can_download_files(): void
    {
        $application = Application::factory()->accepted()->create();

        $this->actingAs($application->worker)->post(route('worker.submissions.store', $application), [
            'note' => 'Here it is',
            'files' => [UploadedFile::fake()->create('work.pdf', 20, 'application/pdf')],
        ]);

        $file = Submission::first()->files->first();

        $this->actingAs($application->worker)->get(route('files.download', $file))->assertOk();
        $this->actingAs($application->job->employer)->get(route('files.download', $file))->assertOk();
        $this->actingAs(User::factory()->gigWorker()->create())->get(route('files.download', $file))->assertForbidden();
        $this->actingAs(User::factory()->contractEntity()->create())->get(route('files.download', $file))->assertForbidden();
    }

    public function test_scheduled_task_approves_old_pending_submissions_automatically(): void
    {
        config(['gigs.auto_approve_days' => 7]);

        $old = Submission::factory()->create(['submitted_at' => now()->subDays(8)->startOfSecond()]);
        $recent = Submission::factory()->create(['submitted_at' => now()->subDays(2)]);

        $this->artisan('gigs:auto-approve')->assertSuccessful();

        $this->assertSame(SubmissionStatus::Approved, $old->refresh()->status);
        $this->assertSame(ApprovalMethod::Automatic, $old->application->approval_method);
        $this->assertSame(SubmissionStatus::Pending, $recent->refresh()->status);

        Notification::assertSentTo($old->application->worker, SubmissionApproved::class);
        Notification::assertSentTo($old->application->job->employer, JobCompleted::class);

        $this->assertSame(ApplicationStage::Completed, $old->application->stage);
        $this->assertTrue($old->application->completed_at->equalTo($old->submitted_at));
        $this->assertSame(ApplicationStage::Accepted, $recent->application->stage);

        // More than three days have passed since the completion time, so the payment reminder is due at once.
        $this->artisan('gigs:payment-reminders')->assertSuccessful();
        Notification::assertSentToTimes($old->application->job->employer, PaymentReminder::class, 1);
    }

    public function test_approval_reminder_is_sent_once_after_five_days(): void
    {
        $due = Submission::factory()->create(['submitted_at' => now()->subDays(5)]);
        $early = Submission::factory()->create(['submitted_at' => now()->subDays(4)]);
        $overdue = Submission::factory()->create(['submitted_at' => now()->subDays(7)]);
        $answered = Submission::factory()->create(['submitted_at' => now()->subDays(6), 'status' => SubmissionStatus::ChangesRequested]);

        $this->artisan('gigs:approval-reminders')->assertSuccessful();
        $this->artisan('gigs:approval-reminders')->assertSuccessful();

        Notification::assertSentToTimes($due->application->job->employer, ApprovalReminder::class, 1);
        $this->assertNotNull($due->refresh()->approval_reminded_at);
        $this->assertSame(SubmissionStatus::Pending, $due->status);

        foreach ([$early, $overdue, $answered] as $other) {
            Notification::assertNotSentTo($other->application->job->employer, ApprovalReminder::class);
        }

        // Still no response on day seven: approved automatically.
        $this->travel(2)->days();
        $this->artisan('gigs:auto-approve');
        $this->assertSame(ApplicationStage::Completed, $due->application->refresh()->stage);
    }

    public function test_tracker_shows_when_a_pending_submission_is_approved_automatically(): void
    {
        $submission = Submission::factory()->create(['submitted_at' => now()->subDay()]);
        $application = $submission->application;

        foreach ([$application->worker, $application->job->employer] as $party) {
            $this->actingAs($party)->get(route('applications.show', $application))
                ->assertOk()
                ->assertSee('on '.$submission->submitted_at->format('j M Y, g:i A').'. If there is no response')
                ->assertSee('automatically on '.$submission->submitted_at->addDays(7)->format('j M Y, g:i A'));
        }
    }

    public function test_migration_completes_jobs_that_were_waiting_for_finish_job(): void
    {
        $application = Application::factory()->accepted()->create(['approved_at' => now()->subDay(), 'approval_method' => ApprovalMethod::Manual]);
        $submission = Submission::factory()->for($application)->create([
            'status' => SubmissionStatus::Approved,
            'submitted_at' => now()->subDays(2)->startOfSecond(),
        ]);
        $inProgress = Application::factory()->accepted()->create();

        $migration = require database_path('migrations/2026_12_27_000001_add_approval_reminded_at_to_submissions_table.php');
        $migration->down();
        $migration->up();

        $this->assertSame(ApplicationStage::Completed, $application->refresh()->stage);
        $this->assertTrue($application->completed_at->equalTo($submission->submitted_at));
        $this->assertSame(ApplicationStage::Accepted, $inProgress->refresh()->stage);
    }
}
