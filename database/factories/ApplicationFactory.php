<?php

namespace Database\Factories;

use App\Enums\ApplicationStage;
use App\Enums\ApprovalMethod;
use App\Enums\JobStatus;
use App\Models\Application;
use App\Models\Job;
use App\Models\Submission;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * States follow the job tracker, so each one also puts the job in the
 * status the spec expects at that stage.
 *
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'job_id' => Job::factory(),
            'user_id' => User::factory()->gigWorker(),
            'message' => fake()->randomElement([
                'I have done this kind of work before and can start on the first day.',
                'I am a student and free on these dates. I learn quickly and am always on time.',
                'I live nearby and have my own transport, so getting there is no problem.',
                'I worked a similar part-time job last semester. Happy to answer any questions.',
            ]),
            'stage' => ApplicationStage::Applied,
            'applied_at' => now()->subDays(3),
        ];
    }

    public function accepted(): static
    {
        return $this->state(fn (array $attributes) => [
            'stage' => ApplicationStage::Accepted,
            'accepted_at' => now()->subDays(2),
        ])->afterCreating(function (Application $application) {
            $application->job->forceFill(['status' => JobStatus::InProgress])->save();
        });
    }

    /**
     * Accepted, for a job that started yesterday and ends tomorrow. The state
     * brings its own job, so it does not go together with for().
     */
    public function started(): static
    {
        return $this->accepted()->state(fn (array $attributes) => ['job_id' => Job::factory()->started()]);
    }

    /**
     * Only the Gig Worker has clicked Finish job.
     */
    public function workerFinished(?CarbonInterface $at = null): static
    {
        $at ??= now();

        return $this->state(fn (array $attributes) => ['worker_finished_at' => $at])
            ->afterCreating(function (Application $application) use ($at) {
                Submission::factory()->for($application)->create(['submitted_at' => $at]);
            });
    }

    /**
     * Only the Contract Entity has clicked Finish job.
     */
    public function employerFinished(?CarbonInterface $at = null): static
    {
        return $this->state(fn (array $attributes) => ['employer_finished_at' => $at ?? now()]);
    }

    /**
     * Both parties clicked Finish job, so the job is closed.
     */
    public function completed(): static
    {
        return $this->accepted()->state(fn (array $attributes) => [
            'stage' => ApplicationStage::Completed,
            'worker_finished_at' => now()->subDay(),
            'employer_finished_at' => now()->subHours(12),
            'completed_at' => now()->subHours(12),
            'approved_at' => now()->subHours(12),
            'approval_method' => ApprovalMethod::Manual,
        ])->afterCreating(function (Application $application) {
            $application->job->forceFill(['status' => JobStatus::Closed])->save();
        });
    }
}
