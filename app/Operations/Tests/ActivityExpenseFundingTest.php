<?php

declare(strict_types=1);

namespace App\Operations\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Entities\ExpenseKind;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use App\Participation\Entities\PaymentMethod;
use App\Participation\Services\FundTransferService;
use PHPUnit\Framework\Attributes\Test;

final class ActivityExpenseFundingTest extends TestCase
{
    #[Test]
    public function when_the_main_treasurer_pays_for_an_activity_without_funds_then_main_treasury_funds_it(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 10000);
        $activity = Activity::factory()->create(['budget_amount' => 20000]);
        $organiser = User::factory()->create();
        $activity->organisers()->attach($organiser);

        $response = $this->actingAs($mainTreasurer)
            ->post(route('operations.activities.expenses.store', $activity), $this->payload(4000));

        $response->assertRedirect(route('operations.activities.show', $activity));
        $this->assertSame(1, ActivityExpense::query()->count());

        $funding = FundTransfer::query()->where('direction', FundTransferDirection::MainToOrganiser)->sole();
        $this->assertSame(FundTransferDirection::MainToOrganiser, $funding->direction);
        $this->assertSame('4000.00', $funding->amount);
        $this->assertSame(FundTransferStatus::Confirmed, $funding->status);
        $this->assertSame($organiser->getKey(), $funding->to_user_id);
        $this->assertSame(6000.0, app(FundTransferService::class)->cashHeldBy($mainTreasurer)['total']);
    }

    #[Test]
    public function when_the_activity_already_holds_the_money_then_no_handover_is_created(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $activity = Activity::factory()->create(['budget_amount' => 20000]);
        $organiser = User::factory()->create();
        $activity->organisers()->attach($organiser);
        $this->fundActivity($activity, $organiser, 5000);

        $this->actingAs($mainTreasurer)
            ->post(route('operations.activities.expenses.store', $activity), $this->payload(4000))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, FundTransfer::query()->count());
        $this->assertSame(1000.0, app(FundTransferService::class)->activityBalance($activity));
    }

    #[Test]
    public function when_neither_the_activity_nor_the_treasury_can_cover_the_payment_then_it_is_rejected(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $activity = Activity::factory()->create(['budget_amount' => 20000]);
        $activity->organisers()->attach(User::factory()->create());

        $this->actingAs($mainTreasurer)
            ->post(route('operations.activities.expenses.store', $activity), $this->payload(4000))
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, ActivityExpense::query()->count());
        $this->assertSame(0, FundTransfer::query()->count());
    }

    #[Test]
    public function when_the_payment_is_above_the_activity_budget_then_it_is_rejected(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 10000);
        $activity = Activity::factory()->create(['budget_amount' => 1000]);
        $activity->organisers()->attach(User::factory()->create());

        $this->actingAs($mainTreasurer)
            ->post(route('operations.activities.expenses.store', $activity), $this->payload(2000))
            ->assertSessionHasErrors(['amount' => 'This amount is more than the remaining budget for this activity.']);

        $this->assertSame(0, ActivityExpense::query()->count());
        $this->assertSame(0, FundTransfer::query()->where('direction', FundTransferDirection::MainToOrganiser)->count());
    }

    #[Test]
    public function when_the_batch_treasurer_pays_for_an_activity_then_the_batch_funds_it(): void
    {
        $batch = Batch::factory()->create();
        $treasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);
        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => '10000.00']);

        $activity = Activity::factory()->create(['budget_amount' => 20000]);
        $organiser = User::factory()->create();
        $activity->organisers()->attach([$organiser->getKey(), $treasurer->getKey()]);

        $before = app(FundTransferService::class)->forBatch($batch)['inHand'];

        $this->actingAs($treasurer)
            ->withSession(['active_duty' => Duty::Organiser->value])
            ->post(route('operations.activities.expenses.store', $activity), $this->payload(3000))
            ->assertSessionHasNoErrors();

        $funding = FundTransfer::query()->where('direction', FundTransferDirection::BatchToOrganiser)->sole();
        $this->assertSame(FundTransferDirection::BatchToOrganiser, $funding->direction);
        $this->assertSame($batch->id, $funding->batch_id);
        $this->assertSame('3000.00', $funding->amount);
        $this->assertSame(
            round($before - 3000, 2),
            app(FundTransferService::class)->forBatch($batch)['inHand'],
        );
    }

    #[Test]
    public function when_a_payment_increases_then_the_difference_is_funded(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 10000);
        $activity = Activity::factory()->create(['budget_amount' => 20000]);
        $expense = ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 1000]);

        $this->actingAs($mainTreasurer)
            ->patch(route('operations.activities.expenses.update', [$activity, $expense]), [
                'amount' => 3000,
                'kind' => ExpenseKind::Final->value,
                'paid_at' => '2026-11-29',
                'method' => PaymentMethod::Cash->value,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('2000.00', FundTransfer::query()->where('direction', FundTransferDirection::MainToOrganiser)->sole()->amount);
        $this->assertSame(8000.0, app(FundTransferService::class)->cashHeldBy($mainTreasurer)['total']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(float $amount): array
    {
        return [
            'amount' => $amount,
            'kind' => ExpenseKind::Advance->value,
            'paid_at' => '2026-11-28',
            'method' => PaymentMethod::Cash->value,
        ];
    }

    private function seedMainFunds(User $mainTreasurer, float $amount): void
    {
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        FundTransfer::factory()->create([
            'batch_id' => $batch->id,
            'direction' => FundTransferDirection::BatchToMain,
            'from_user_id' => $batchTreasurer->getKey(),
            'from_user_name' => $batchTreasurer->name,
            'to_user_id' => $mainTreasurer->getKey(),
            'to_user_name' => $mainTreasurer->name,
            'amount' => $amount,
            'status' => FundTransferStatus::Confirmed,
        ]);
    }

    private function fundActivity(Activity $activity, User $organiser, float $amount): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        FundTransfer::factory()->create([
            'batch_id' => null,
            'activity_id' => $activity->getKey(),
            'direction' => FundTransferDirection::MainToOrganiser,
            'from_user_id' => $mainTreasurer->getKey(),
            'from_user_name' => $mainTreasurer->name,
            'to_user_id' => $organiser->getKey(),
            'to_user_name' => $organiser->name,
            'amount' => $amount,
            'status' => FundTransferStatus::Confirmed,
        ]);
    }
}
