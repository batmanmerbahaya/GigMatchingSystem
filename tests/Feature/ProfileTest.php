<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\ApplicationStage;
use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Job;
use App\Models\User;
use App\Notifications\ApplicationCancelled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * UC15 Manage Profile and UC20 Delete Account.
 */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs(User::factory()->create())->get('/profile')->assertOk();
        $this->actingAs(User::factory()->contractEntity()->create())->get('/profile')->assertOk();
    }

    public function test_worker_can_update_the_phone_number_and_bio(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', ['phone_number' => '019-8887777', 'bio' => 'I can cook.'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame('019-8887777', $user->phone_number);
        $this->assertSame('I can cook.', $user->gigWorker->bio);
        $this->patch('/profile', ['phone_number' => 'abc'])->assertSessionHasErrors('phone_number');
    }

    /** PRO-07 */
    public function test_the_profile_is_read_only_until_edit_profile_is_clicked(): void
    {
        $worker = User::factory()->create(['phone_number' => '013-9876543']);
        $worker->gigWorker()->updateOrCreate([], ['bio' => 'I can cook.']);

        foreach ([$worker, User::factory()->contractEntity()->create(['phone_number' => '013-9876543'])] as $user) {
            $this->actingAs($user)->get('/profile')
                ->assertSee('Edit profile')->assertSee('013-9876543')
                ->assertDontSee('Save profile')->assertDontSee('name="phone_number"', false)->assertDontSee('name="bio"', false);
            $this->get('/profile?edit=1')
                ->assertSee('Save profile')->assertSee('Cancel')->assertSee('name="phone_number"', false)
                ->assertDontSee('Edit profile');
        }

        // A refused save opens the form again, with what was typed.
        $this->actingAs($worker)->from('/profile')->followingRedirects()
            ->patch('/profile', ['phone_number' => 'abc', 'bio' => 'I can bake.'])
            ->assertSee('Save profile')->assertSee('value="abc"', false)->assertSee('I can bake.');

        // A saved profile is read only again.
        $this->followingRedirects()->patch('/profile', ['phone_number' => '019-8887777', 'bio' => 'I can bake.'])
            ->assertSee('Profile saved.')->assertSee('Edit profile')->assertSee('019-8887777')->assertSee('I can bake.');
    }

    /** PRO-05 */
    public function test_the_details_from_registration_cannot_be_changed(): void
    {
        Notification::fake();
        $locked = ['name' => 'New Name', 'email' => 'new@example.com', 'role' => 'gig_worker', 'entity_type' => 'individual', 'organisation_name' => 'New Shop'];
        $employer = User::factory()->contractEntity()->create();
        $employer->contractEntity->update(['entity_type' => 'business', 'organisation_name' => 'Kedai Runcit Ali']);

        foreach ([User::factory()->create(), $employer] as $user) {
            $before = $user->refresh()->only('name', 'email', 'role', 'email_verified_at');

            $page = $this->actingAs($user)->get('/profile?edit=1')->assertSee($user->name)->assertSee($user->email);
            foreach (array_keys($locked) as $field) {
                $page->assertDontSee('name="'.$field.'"', false);
            }

            $this->patch('/profile', $locked + ['phone_number' => '019-8887777'])->assertSessionHasNoErrors();
            $this->assertEquals($before, $user->refresh()->only('name', 'email', 'role', 'email_verified_at'));
            $this->assertSame('019-8887777', $user->phone_number);
        }

        $this->get('/profile')->assertSee('Business')->assertSee('Kedai Runcit Ali');
        $this->assertDatabaseHas('contract_entities', ['user_id' => $employer->id, 'entity_type' => 'business', 'organisation_name' => 'Kedai Runcit Ali']);
        Notification::assertNothingSent();
    }

    public function test_delete_account_anonymises_the_user_and_keeps_records(): void
    {
        Notification::fake();

        $employer = User::factory()->contractEntity()->create(['email' => 'boss@example.com']);
        $openJob = Job::factory()->for($employer, 'employer')->create();
        $waiting = Application::factory()->for($openJob)->create();
        $doneJob = Job::factory()->for($employer, 'employer')->create();
        $finished = Application::factory()->completed()->for($doneJob)->create();

        $this->actingAs($employer)
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();

        $employer->refresh();
        $this->assertSame(AccountStatus::Deleted, $employer->account_status);
        $this->assertNotNull($employer->deleted_at);
        $this->assertSame('Deleted account', $employer->name);
        $this->assertNotSame('boss@example.com', $employer->email);
        $this->assertNull($employer->password);
        $this->assertNull($employer->phone_number);

        // Open jobs are closed and waiting applicants cancelled and emailed.
        $this->assertSame(JobStatus::Closed, $openJob->refresh()->status);
        $this->assertSame(ApplicationStage::Cancelled, $waiting->refresh()->stage);
        Notification::assertSentTo($waiting->worker, ApplicationCancelled::class);

        // The other party keeps their records.
        $this->assertSame(ApplicationStage::Completed, $finished->refresh()->stage);
        $this->assertDatabaseHas('jobs', ['id' => $doneJob->id]);
    }

    public function test_deleted_account_cannot_log_in_again(): void
    {
        $user = User::factory()->create(['email' => 'gone@example.com']);

        $this->actingAs($user)->delete('/profile', ['password' => 'password']);

        $this->post('/login', ['email' => 'gone@example.com', 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_delete_account_is_blocked_while_an_accepted_job_is_not_completed(): void
    {
        $application = Application::factory()->accepted()->create();
        $worker = $application->worker;

        $this->actingAs($worker)
            ->from('/profile')
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertSame(AccountStatus::Active, $worker->refresh()->account_status);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/profile')
            ->delete('/profile', ['password' => 'wrong-password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertSame(AccountStatus::Active, $user->refresh()->account_status);
    }
}
