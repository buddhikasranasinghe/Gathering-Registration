<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Participation\Entities\Batch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'role' => UserRole::User,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the user is a batch treasurer.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin,
            'batch_id' => Batch::factory(),
        ]);
    }

    /**
     * Indicate that the user is a main treasurer.
     */
    public function mainTreasurer(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::MainTreasurer,
        ]);
    }

    /**
     * Indicate that the user is a counter.
     */
    public function counter(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Counter,
        ]);
    }

    /**
     * Indicate that the user is a super administrator.
     */
    public function superAdmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::SuperAdmin,
        ]);
    }
}
