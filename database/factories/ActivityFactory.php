<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Operations\Entities\Activity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    protected $model = Activity::class;

    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Morning snack', 'Lunch', 'Photography', 'Logistics']),
            'scheduled_at' => now()->addDays(fake()->numberBetween(1, 30))->toDateString(),
            'budget_amount' => fake()->randomFloat(2, 50000, 200000),
            'agreed_amount' => null,
            'vendor_id' => null,
            'notes' => null,
            'created_by' => null,
        ];
    }
}
