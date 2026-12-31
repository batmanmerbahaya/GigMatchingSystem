<?php

namespace Tests\Feature;

use App\Enums\ApplicationStage;
use App\Models\Application;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\FilesSubmitted;
use App\Notifications\FinishJobClicked;
use App\Support\UpNext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Submit files (UC06, WRK-15 to WRK-20, EML-08), separate from Finish job.
 */
class SubmitFilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
    }

    private function submit(Application $application, array $data = [])
    {
        return $this->actingAs($application->worker)->post(route('worker.applications.files', $application), $data + ['files' => [$this->pdf()]]);
    }

    private function pdf(string $name = 'poster.pdf', int $kb = 10): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kb, 'application/pdf');
    }

    /** WRK-15 to WRK-17 */
    public function test_drafts_need_no_response_and_do_not_start_the_seven_days(): void
    {
        $application = Application::factory()->started()->create();
        $employer = $application->job->employer;

        $this->submit($application, ['note' => 'First draft.'])->assertSessionHasNoErrors()
            ->assertRedirect(route('applications.show', $application).'#files');
        $this->submit($application)->assertSessionHasNoErrors();

        $this->assertSame(['First draft.', null], $application->submissions()->orderBy('id')->pluck('note')->all());
        $this->assertNull($application->refresh()->worker_finished_at);
        $this->assertNull($application->autoCompletesAt());
        $this->assertTrue(UpNext::for($employer)->isEmpty());

        Notification::assertSentToTimes($employer, FilesSubmitted::class, 2);
        Notification::assertNotSentTo($employer, FinishJobClicked::class);

        $this->actingAs($employer)->get(route('applications.show', $application))->assertOk()
            ->assertSeeInOrder(['Submission 2', 'Submission 1', 'First draft.'])
            ->assertDontSee('>Not finished</summary>', false)
            ->assertDontSee('>Submit files</button>', false);

        $this->travel(30)->days();
        $this->artisan('gigs:auto-complete');
        $this->assertSame(ApplicationStage::Accepted, $application->refresh()->stage);
    }

    /** WRK-18 */
    public function test_files_can_be_submitted_from_the_start_date_until_finish_job_and_again_after_not_finished(): void
    {
        $application = Application::factory()->accepted()->create();
        $button = '>Submit files</button>';

        $this->submit($application)->assertSessionHas('error', 'Files can be submitted from the start date of the job.');
        $this->get(route('applications.show', $application))->assertDontSee($button, false);

        $this->travelTo($application->job->start_date);
        $this->get(route('applications.show', $application))->assertSee($button, false);
        $this->submit($application)->assertSessionMissing('error');

        $this->post(route('worker.applications.finish', $application));
        $this->submit($application)->assertSessionHas('error', 'You have clicked Finish job, so files can no longer be submitted.');
        $this->get(route('applications.show', $application))->assertDontSee($button, false);

        $this->actingAs($application->job->employer)
            ->patch(route('employer.applications.not-finished', $application), ['reason' => 'partly_done', 'comment' => 'The back page is missing.']);
        $this->actingAs($application->worker)->get(route('applications.show', $application))->assertSee($button, false);
        $this->submit($application)->assertSessionMissing('error');

        $this->assertDatabaseCount('submissions', 2);
    }

    /** WRK-19, WRK-20 */
    public function test_finish_job_is_only_a_click(): void
    {
        $application = Application::factory()->started()->create();

        $this->actingAs($application->worker)
            ->post(route('worker.applications.finish', $application), ['note' => 'Done.', 'files' => [$this->pdf()]]);

        $this->assertNotNull($application->refresh()->worker_finished_at);
        $this->assertDatabaseCount('submissions', 0);
        Notification::assertSentTo($application->job->employer, FinishJobClicked::class);
    }

    public function test_only_the_accepted_gig_worker_can_submit_files(): void
    {
        $application = Application::factory()->started()->create();
        $url = route('worker.applications.files', $application);

        $this->actingAs(User::factory()->gigWorker()->create())->post($url, ['files' => [$this->pdf()]])->assertForbidden();
        $this->actingAs($application->job->employer)->post($url, ['files' => [$this->pdf()]])->assertForbidden();

        $applied = Application::factory()->create();
        $this->submit($applied)->assertSessionHas('error');

        $completed = Application::factory()->completed()->create();
        $this->submit($completed)->assertSessionHas('error', 'This job is already Completed.');

        $this->assertDatabaseCount('submissions', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_files_are_private(): void
    {
        $application = Application::factory()->started()->create();
        $this->submit($application, ['files' => [$this->pdf(), UploadedFile::fake()->create('preview.png', 50, 'image/png')]]);

        $submission = Submission::firstOrFail();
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

    /** WRK-16 */
    public function test_file_count_size_and_type_are_validated(): void
    {
        $application = Application::factory()->started()->create();

        $this->submit($application, ['files' => []])->assertSessionHasErrors(['files' => 'Please choose at least one file.']);
        $this->submit($application, ['files' => array_map(fn ($i) => $this->pdf("f{$i}.pdf"), range(1, 6))])->assertSessionHasErrors('files');
        $this->submit($application, ['files' => [$this->pdf('big.pdf', 10241)]])->assertSessionHasErrors('files.0');
        $this->submit($application, ['files' => [UploadedFile::fake()->create('tool.exe', 10, 'application/x-msdownload')]])->assertSessionHasErrors('files.0');
        $this->submit($application, ['note' => str_repeat('a', 2001)])->assertSessionHasErrors('note');

        $this->assertDatabaseCount('submissions', 0);
        Notification::assertNothingSent();
    }

    /** EML-08 */
    public function test_the_email_says_that_no_response_is_needed(): void
    {
        $application = Application::factory()->started()->create();
        $this->submit($application, ['note' => 'Draft [one](https://example.com)']);

        Notification::assertSentTo($application->job->employer, function (FilesSubmitted $mail) use ($application) {
            $html = html_entity_decode((string) $mail->toMail($application->job->employer)->render(), ENT_QUOTES);
            $this->assertStringContainsString('No response is needed.', $html);
            $this->assertStringContainsString('Note: Draft [one](https://example.com)', $html);

            return true;
        });
    }
}
