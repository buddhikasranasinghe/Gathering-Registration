<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Identity\Entities\User;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferMethod;
use App\Participation\Entities\FundTransferStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FundTransfer>
 */
class FundTransferFactory extends Factory
{
    protected $model = FundTransfer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'batch_id' => Batch::factory(),
            'from_user_id' => User::factory()->admin(),
            'to_user_id' => User::factory()->mainTreasurer(),
            'from_user_name' => fake()->name(),
            'to_user_name' => fake()->name(),
            'amount' => fake()->randomFloat(2, 100, 20000),
            'method' => FundTransferMethod::Cash,
            'reference' => null,
            'note' => null,
            'handed_over_at' => now()->toDateString(),
            'status' => FundTransferStatus::Pending,
            'confirmed_by' => null,
            'confirmed_at' => null,
        ];
    }

    public function confirmed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => FundTransferStatus::Confirmed,
            'confirmed_by' => User::factory(),
            'confirmed_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => FundTransferStatus::Rejected,
            'confirmed_by' => null,
            'confirmed_at' => null,
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => FundTransferStatus::Cancelled,
            'confirmed_by' => null,
            'confirmed_at' => null,
        ]);
    }
}
