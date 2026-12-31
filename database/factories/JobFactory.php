<?php

namespace Database\Factories;

use App\Enums\JobCategory;
use App\Enums\JobStatus;
use App\Enums\PayType;
use App\Models\Job;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Titles and descriptions follow the category, so factory jobs read like
 * real listings in the browser and in screenshots.
 *
 * @extends Factory<Job>
 */
class JobFactory extends Factory
{
    /**
     * A sample title and description for each category.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const SAMPLES = [
        'food_and_beverage' => ['Cafe helper', 'Take orders, serve drinks and keep the tables clean during the lunch rush. No experience needed, we will train you on the first day.'],
        'retail' => ['Retail assistant', 'Help customers on the shop floor, restock shelves and keep the store tidy. You should be comfortable speaking Malay and English.'],
        'event' => ['Event crew', 'Set up chairs and tables before the event, help guests during it and clear up afterwards. Lunch and a crew shirt are provided.'],
        'delivery' => ['Delivery rider', 'Deliver orders to customers within 5 km of the shop. You need your own motorcycle, a valid licence and a phone with mobile data.'],
        'tutoring' => ['Tuition helper', 'Help two primary school students with their homework and revise Mathematics and Science with them after school.'],
        'cleaning' => ['Office cleaner', 'Dust, mop the floors and clean the pantry and toilets of a small office. Cleaning supplies are provided.'],
        'design_digital' => ['Poster designer', 'Design an A3 poster for a shop promotion with our logo, photos and prices. Please send the final file as PDF and PNG.'],
        'data_entry_admin' => ['Data entry clerk', 'Type customer records from paper forms into a spreadsheet. You can work from home and need your own laptop.'],
        'other' => ['General helper', 'Help move boxes and arrange a small storeroom. The work is light and takes about half a day.'],
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addDays(fake()->numberBetween(1, 20))->startOfDay();

        return [
            'user_id' => User::factory()->contractEntity(),
            'category' => fake()->randomElement(JobCategory::cases()),
            'location_id' => Location::factory(),
            'title' => fn (array $attributes) => self::sample($attributes['category'])[0],
            'description' => fn (array $attributes) => self::sample($attributes['category'])[1],
            'pay_rate' => fake()->randomFloat(2, 10, 300),
            'pay_type' => fake()->randomElement(PayType::cases()),
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->addDays(fake()->numberBetween(0, 6))->toDateString(),
            'status' => JobStatus::Open,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function sample(JobCategory|string $category): array
    {
        $key = $category instanceof JobCategory ? $category->value : $category;

        return self::SAMPLES[$key] ?? self::SAMPLES['other'];
    }

    /**
     * Started yesterday and ends tomorrow, so Finish job is available.
     */
    public function started(): static
    {
        return $this->state(fn (array $attributes) => [
            'start_date' => today()->subDay()->toDateString(),
            'end_date' => today()->addDay()->toDateString(),
        ]);
    }

    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => ['status' => JobStatus::InProgress]);
    }

    public function hidden(): static
    {
        return $this->state(fn (array $attributes) => ['status' => JobStatus::Hidden]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => JobStatus::Closed]);
    }
}
