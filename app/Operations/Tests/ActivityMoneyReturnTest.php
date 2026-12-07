<?php

declare(strict_types=1);

namespace App\Operations\Tests;

use App\Audit\Entities\AuditLog;
use App\Foundation\Tests\TestCase;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityExpense;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferMethod;
use App\Participation\Entities\FundTransferStatus;
use PHPUnit\Framework\Attributes\Test;

final class ActivityMoneyReturnTest extends TestCase
{
    #[Test]
    public function test_organiser_returns_leftover_money_to_the_main_treasurer(): void
    {
        $organiser = User::factory()->create(['name' => 'Kamala Silva']);
        $activity = $this->activityWithFunds($organiser, 5000, 1000);
        $mainTreasurer = User::factory()->mainTreasurer()->create(['name' => 'Nimal Perera']);

        $response = $this->actingAs($organiser)->post(
            route('operations.activities.returns.store', $activity),
            $this->payload($mainTreasurer->id, 2500),
        );

        $response->assertRedirect(route('operations.activities.show', $activity));
        $response->assertSessionHas('status', 'Leftover money handed over. The treasurer must confirm it.');

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::OrganiserToMain)->sole();

        $this->assertSame($organiser->id, $transfer->from_user_id);
        $this->assertSame('Kamala Silva', $transfer->from_user_name);
        $this->assertSame($mainTreasurer->id, $transfer->to_user_id);
        $this->assertSame('Nimal Perera', $transfer->to_user_name);
        $this->assertSame($activity->id, $transfer->activity_id);
        $this->assertNull($transfer->batch_id);
        $this->assertSame('2500.00', $transfer->amount);
        $this->assertSame(FundTransferStatus::Pending, $transfer->status);
        $this->assertSame(1, AuditLog::query()
            ->where('subject_type', FundTransfer::class)
            ->where('subject_id', $transfer->id)
            ->where('description', 'created')
            ->count());
    }

    #[Test]
    public function test_confirmed_return_reduces_the_activity_balance(): void
    {
        $organiser = User::factory()->create();
        $activity = $this->activityWithFunds($organiser, 5000, 1000);
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $this->actingAs($organiser)->post(
            route('operations.activities.returns.store', $activity),
            $this->payload($mainTreasurer->id, 2500),
        )->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::OrganiserToMain)->sole();

        $this->actingAs($mainTreasurer)->post(route('fund-transfers.confirm', $transfer))
            ->assertRedirect(route('treasury.index', ['section' => 'handovers', 'direction' => 'receive']))
            ->assertSessionHas('status', 'Handover confirmed.');

        $response = $this->actingAs($organiser)->get(route('operations.activities.show', $activity));

        $response->assertViewHas('activityFunds', fn (array $funds): bool => $funds['received'] === 5000.0
            && $funds['spent'] === 1000.0
            && $funds['returned'] === 2500.0
            && $funds['available'] === 1500.0
            && $funds['history']->contains($transfer->fresh()));
    }

    #[Test]
    public function test_the_return_button_is_only_enabled_when_the_activity_is_completed_with_leftover_money(): void
    {
        $organiser = User::factory()->create();
        $completed = $this->activityWithFunds($organiser, 5000, 1000);

        $response = $this->actingAs($organiser)->get(route('operations.activities.show', $completed));

        $response->assertOk();
        $response->assertSee('data-dialog-open="return-money"', false);
        $response->assertSee('id="return-money"', false);

        $pending = Activity::factory()->create(['name' => 'Dinner']);
        $pending->organisers()->attach($organiser);
        $this->receiveMoney($pending, $organiser, 3000);

        $response = $this->actingAs($organiser)->get(route('operations.activities.show', $pending));

        $response->assertOk();
        $response->assertDontSee('data-dialog-open="return-money"', false);
        $response->assertDontSee('id="return-money"', false);
        $response->assertSee('Available after the activity is marked as completed.');
    }

    #[Test]
    public function test_the_return_hint_explains_when_expenses_exceed_money_received(): void
    {
        $organiser = User::factory()->create();
        $activity = Activity::factory()->completed()->create(['name' => 'Lunch']);
        $activity->organisers()->attach($organiser);
        ActivityExpense::factory()->for($activity)->create(['amount' => 1000]);

        $response = $this->actingAs($organiser)->get(route('operations.activities.show', $activity));

        $response->assertOk();
        $response->assertSee('No leftover money to return. Expenses (1,000.00) exceed money received (0.00).');
        $response->assertDontSee('data-dialog-open="return-money"', false);
    }

    #[Test]
    public function test_organiser_returns_leftover_money_to_a_chosen_batch_treasurer(): void
    {
        $organiser = User::factory()->create();
        $activity = $this->activityWithFunds($organiser, 3000);
        $batch = Batch::factory()->create(['name' => 'Forty']);
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $this->actingAs($organiser)->post(
            route('operations.activities.returns.store', $activity),
            $this->payload($batchTreasurer->id, 1200),
        )->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::OrganiserToBatch)->sole();

        $this->assertSame($batch->id, $transfer->batch_id);
        $this->assertSame($batchTreasurer->id, $transfer->to_user_id);

        $this->actingAs($batchTreasurer)->post(route('fund-transfers.confirm', $transfer))
            ->assertRedirect(route('treasury.batches.show', [
                'batch' => $batch,
                'section' => 'handovers',
                'direction' => 'receive',
            ]))
            ->assertSessionHas('status', 'Handover confirmed.');

        $response = $this->actingAs($batchTreasurer)->get(route('treasury.batches.show', [
            'batch' => $batch,
            'section' => 'handovers',
            'direction' => 'receive',
        ]));

        $response->assertViewHas('handovers', fn (array $handovers): bool => $handovers['received'] === 1200.0
            && $handovers['inHand'] === 1200.0
            && $handovers['incoming']->contains($transfer->fresh()));
    }

    #[Test]
    public function test_an_organiser_who_is_also_main_treasurer_can_return_money_to_themselves(): void
    {
        $dual = User::factory()->mainTreasurer()->create(['name' => 'Dual Treasurer']);
        $activity = $this->activityWithFunds($dual, 5000, 1000);

        $response = $this->actingAs($dual)
            ->withSession(['active_duty' => Duty::Organiser->value])
            ->post(
                route('operations.activities.returns.store', $activity),
                $this->payload($dual->id, 2000),
            );

        $response->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::OrganiserToMain)->sole();

        $this->assertSame($dual->id, $transfer->from_user_id);
        $this->assertSame($dual->id, $transfer->to_user_id);
        $this->assertSame(FundTransferStatus::Pending, $transfer->status);
    }

    #[Test]
    public function test_an_organiser_who_is_not_a_treasurer_cannot_return_money_to_themselves(): void
    {
        $organiser = User::factory()->create();
        $activity = $this->activityWithFunds($organiser, 5000);

        $response = $this->actingAs($organiser)
            ->withSession(['active_duty' => Duty::Organiser->value])
            ->post(
                route('operations.activities.returns.store', $activity),
                $this->payload($organiser->id, 1000),
            );

        $response->assertSessionHasErrors(['to_user_id' => 'Choose the Main Treasurer or a batch treasurer.']);
        $this->assertSame(0, $this->returnCount());
    }

    #[Test]
    public function test_rejects_a_return_before_the_activity_is_completed(): void
    {
        $organiser = User::factory()->create();
        $activity = Activity::factory()->create(['name' => 'Lunch']);
        $activity->organisers()->attach($organiser);
        $this->receiveMoney($activity, $organiser, 3000);
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $response = $this->actingAs($organiser)->post(
            route('operations.activities.returns.store', $activity),
            $this->payload($mainTreasurer->id, 1000),
        );

        $response->assertSessionHasErrors(['activity' => 'Mark the activity as completed before returning money.']);
        $this->assertSame(0, $this->returnCount());
    }

    #[Test]
    public function test_rejects_a_return_above_the_available_activity_balance(): void
    {
        $organiser = User::factory()->create();
        $activity = $this->activityWithFunds($organiser, 3000, 1000);
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $response = $this->actingAs($organiser)->post(
            route('operations.activities.returns.store', $activity),
            $this->payload($mainTreasurer->id, 2000.01),
        );

        $response->assertSessionHasErrors(['amount' => 'This amount is more than the balance available for this activity.']);
        $this->assertSame(0, $this->returnCount());
    }

    #[Test]
    public function test_rejects_a_recipient_who_is_not_a_treasurer(): void
    {
        $organiser = User::factory()->create();
        $activity = $this->activityWithFunds($organiser, 3000);

        $response = $this->actingAs($organiser)->post(
            route('operations.activities.returns.store', $activity),
            $this->payload(User::factory()->create()->id, 1000),
        );

        $response->assertSessionHasErrors(['to_user_id' => 'Choose the Main Treasurer or a batch treasurer.']);
        $this->assertSame(0, $this->returnCount());
    }

    #[Test]
    public function test_user_who_does_not_organise_the_activity_cannot_return_its_money(): void
    {
        $organiser = User::factory()->create();
        $activity = $this->activityWithFunds($organiser, 3000);
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $response = $this->actingAs(User::factory()->create())->post(
            route('operations.activities.returns.store', $activity),
            $this->payload($mainTreasurer->id, 1000),
        );

        $response->assertForbidden();
        $this->assertSame(0, $this->returnCount());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(int $toUserId, float|string $amount, array $overrides = []): array
    {
        return [
            'to_user_id' => $toUserId,
            'amount' => $amount,
            'method' => FundTransferMethod::Cash->value,
            'handed_over_at' => '2026-11-28',
            'reference' => 'RETURN-1',
            'note' => 'Leftover money',
            ...$overrides,
        ];
    }

    private function activityWithFunds(User $organiser, float $received, float $spent = 0): Activity
    {
        $activity = Activity::factory()->completed()->create(['name' => 'Lunch']);
        $activity->organisers()->attach($organiser);

        $this->receiveMoney($activity, $organiser, $received);

        if ($spent > 0) {
            ActivityExpense::factory()->for($activity)->create(['amount' => $spent]);
        }

        return $activity;
    }

    private function receiveMoney(Activity $activity, User $organiser, float $amount): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        FundTransfer::factory()->create([
            'batch_id' => null,
            'activity_id' => $activity->id,
            'direction' => FundTransferDirection::MainToOrganiser,
            'from_user_id' => $mainTreasurer->id,
            'from_user_name' => $mainTreasurer->name,
            'to_user_id' => $organiser->id,
            'to_user_name' => $organiser->name,
            'amount' => $amount,
            'status' => FundTransferStatus::Confirmed,
        ]);
    }

    private function returnCount(): int
    {
        return FundTransfer::query()
            ->whereIn('direction', array_map(
                static fn (FundTransferDirection $direction): string => $direction->value,
                FundTransferDirection::organiserOutflows(),
            ))
            ->count();
    }
}
