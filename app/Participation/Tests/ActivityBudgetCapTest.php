<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use PHPUnit\Framework\Attributes\Test;

final class ActivityBudgetCapTest extends TestCase
{
    #[Test]
    public function test_activity_budget_is_shared_between_every_organiser(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 20000);

        $activity = Activity::factory()->create(['budget_amount' => 10000]);
        $kamala = User::factory()->create();
        $nimal = User::factory()->create();
        $activity->organisers()->attach([$kamala->getKey(), $nimal->getKey()]);

        $this->send($mainTreasurer, $kamala, $activity, 7000)->assertSessionHasNoErrors();

        $this->send($mainTreasurer, $nimal, $activity, 4000)
            ->assertSessionHasErrors(['amount' => 'This amount is more than the remaining budget for this activity.']);

        $this->send($mainTreasurer, $nimal, $activity, 3000)->assertSessionHasNoErrors();

        $this->assertSame(2, FundTransfer::query()->where('activity_id', $activity->id)->count());
    }

    #[Test]
    public function test_pending_sent_money_counts_towards_the_activity_budget(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 20000);

        $activity = Activity::factory()->create(['budget_amount' => 5000]);
        $organiser = User::factory()->create();
        $activity->organisers()->attach($organiser);

        $this->send($mainTreasurer, $organiser, $activity, 5000)->assertSessionHasNoErrors();

        $this->assertSame(FundTransferStatus::Pending, FundTransfer::query()->where('activity_id', $activity->id)->sole()->status);

        $this->send($mainTreasurer, $organiser, $activity, 0.01)
            ->assertSessionHasErrors(['amount' => 'This amount is more than the remaining budget for this activity.']);
    }

    #[Test]
    public function test_returned_money_restores_the_activity_budget(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 20000);

        $activity = Activity::factory()->create(['budget_amount' => 10000]);
        $organiser = User::factory()->create();
        $activity->organisers()->attach($organiser);

        $this->send($mainTreasurer, $organiser, $activity, 10000)->assertSessionHasNoErrors();

        FundTransfer::factory()->create([
            'activity_id' => $activity->id,
            'direction' => FundTransferDirection::OrganiserToMain,
            'from_user_id' => $organiser->id,
            'from_user_name' => $organiser->name,
            'to_user_id' => $mainTreasurer->id,
            'to_user_name' => $mainTreasurer->name,
            'amount' => 4000,
            'status' => FundTransferStatus::Pending,
        ]);

        $this->send($mainTreasurer, $organiser, $activity, 4000)->assertSessionHasNoErrors();
    }

    #[Test]
    public function test_payment_above_the_activity_budget_is_rejected(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 20000);

        $activity = Activity::factory()->create(['budget_amount' => 1000]);
        $organiser = User::factory()->create();
        $activity->organisers()->attach($organiser);

        $this->send($mainTreasurer, $organiser, $activity, 1000.01)
            ->assertSessionHasErrors(['amount' => 'This amount is more than the remaining budget for this activity.']);

        $this->assertSame(0, FundTransfer::query()->whereIn('direction', FundTransferDirection::mainOutflows())->count());
    }

    #[Test]
    public function test_batch_handover_to_an_organiser_respects_the_activity_budget(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create();
        $treasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);
        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => '4000.00']);

        $activity = Activity::factory()->create(['budget_amount' => 3000]);
        $organiser = User::factory()->create();
        $activity->organisers()->attach($organiser);

        $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($organiser->id, 4000, ['activity_id' => $activity->id]),
        )->assertSessionHasErrors(['amount' => 'This amount is more than the remaining budget for this activity.']);

        $this->assertSame(0, FundTransfer::query()->count());
    }

    private function send(User $from, User $to, Activity $activity, float $amount)
    {
        return $this->actingAs($from)->post(
            route('fund-transfers.main.store'),
            $this->payload($to->id, $amount, ['activity_id' => $activity->id]),
        );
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
            'method' => 'cash',
            'handed_over_at' => '2026-11-28',
            'reference' => 'BUDGET-1',
            'note' => 'Activity funding',
            ...$overrides,
        ];
    }

    private function seedMainFunds(User $mainTreasurer, float $amount): void
    {
        $sourceBatch = Batch::factory()->create();
        $sourceTreasurer = User::factory()->admin()->create(['batch_id' => $sourceBatch->id]);

        FundTransfer::factory()->create([
            'batch_id' => $sourceBatch->id,
            'direction' => FundTransferDirection::BatchToMain,
            'from_user_id' => $sourceTreasurer->id,
            'from_user_name' => $sourceTreasurer->name,
            'to_user_id' => $mainTreasurer->id,
            'to_user_name' => $mainTreasurer->name,
            'amount' => $amount,
            'status' => FundTransferStatus::Confirmed,
        ]);
    }
}
