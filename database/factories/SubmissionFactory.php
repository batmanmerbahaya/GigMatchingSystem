<?php

namespace Database\Factories;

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
            'application_id' => Application::factory()->started(),
            'note' => fake()->randomElement([
                'Photos of the finished work, as we agreed.',
                'First draft. I will send the final version tomorrow.',
                'Here is the work. Tell me if you would like any changes.',
            ]),
            'submitted_at' => now(),
        ];
    }
}
