<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Entities\ExpenseKind;
use App\Participation\Entities\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityExpense>
 */
class ActivityExpenseFactory extends Factory
{
    protected $model = ActivityExpense::class;

    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory(),
            'amount' => fake()->randomFloat(2, 1000, 50000),
            'kind' => ExpenseKind::Advance,
            'paid_at' => now(),
            'method' => PaymentMethod::Cash,
            'note' => null,
            'recorded_by' => User::factory(),
            'recorded_by_name' => fake()->name(),
            'updated_by' => null,
            'updated_by_name' => null,
        ];
    }
}
