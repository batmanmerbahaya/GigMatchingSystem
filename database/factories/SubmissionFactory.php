<?php

namespace Database\Factories;

use App\Enums\SubmissionStatus;
use App\Models\Application;
use App\Models\Submission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Submission>
 */
class SubmissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'application_id' => Application::factory()->started()->state(['worker_finished_at' => now()]),
            'note' => fake()->randomElement([
                'All done as we agreed. Let me know if anything needs changing.',
                'Finished today. Everything on the list is done.',
                'Here is the work. Tell me if you would like any changes.',
            ]),
            'status' => SubmissionStatus::Pending,
            'submitted_at' => now(),
        ];
    }
}
