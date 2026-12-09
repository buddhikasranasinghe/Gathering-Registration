<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Allocations\Entities\AllocationType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AllocationType>
 */
class AllocationTypeFactory extends Factory
{
    protected $model = AllocationType::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Allocation '.fake()->unique()->numberBetween(1, 9999),
            'per_attendee_quantity' => 1,
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the allocation type is no longer issued.
     */
    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
