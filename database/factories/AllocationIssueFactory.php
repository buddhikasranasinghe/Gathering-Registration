<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Allocations\Entities\AllocationIssue;
use App\Allocations\Entities\AllocationType;
use App\Participation\Entities\IssuedTicket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AllocationIssue>
 */
class AllocationIssueFactory extends Factory
{
    protected $model = AllocationIssue::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'issued_ticket_id' => IssuedTicket::factory(),
            'allocation_type_id' => AllocationType::factory(),
            'quantity' => fake()->numberBetween(1, 3),
            'issued_by' => null,
            'issued_by_name' => null,
        ];
    }
}
