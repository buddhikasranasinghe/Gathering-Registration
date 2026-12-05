<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Operations\Entities\Activity;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferMethod;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Services\FundTransferService;
use PHPUnit\Framework\Attributes\Test;

final class MainTreasuryFundTransferTest extends TestCase
{
    #[Test]
    public function test_main_treasurer_sends_money_to_a_batch_treasurer(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create(['name' => 'Main Treasurer']);
        $this->seedMainFunds($mainTreasurer, 5000);
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $response = $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($batchTreasurer->id, 2000),
        );

        $response->assertRedirect(route('treasury.index', [
            'section' => 'handovers',
            'direction' => 'send',
        ]));
        $response->assertSessionHas('status', 'Money sent. The recipient must confirm it.');

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::MainToBatch)->sole();

        $this->assertSame($mainTreasurer->id, $transfer->from_user_id);
        $this->assertSame('Main Treasurer', $transfer->from_user_name);
        $this->assertSame($batchTreasurer->id, $transfer->to_user_id);
        $this->assertSame($batch->id, $transfer->batch_id);
        $this->assertNull($transfer->activity_id);
        $this->assertSame('2000.00', $transfer->amount);
        $this->assertSame(FundTransferMethod::Cash, $transfer->method);
        $this->assertSame(FundTransferStatus::Pending, $transfer->status);
    }

    #[Test]
    public function test_main_treasurer_sends_money_to_a_user_who_also_holds_a_batch_treasury(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 5000);
        $batch = Batch::factory()->create();
        $dualTreasurer = User::factory()->for($batch)->create(['name' => 'Dual Treasurer']);
        $dualTreasurer->assignRoles([UserRole::MainTreasurer, UserRole::Admin]);

        $response = $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($dualTreasurer->id, 1500),
        );

        $response->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::MainToBatch)->sole();

        $this->assertSame($dualTreasurer->id, $transfer->to_user_id);
        $this->assertSame($batch->id, $transfer->batch_id);
    }

    #[Test]
    public function test_main_treasurer_sends_activity_money_to_an_organiser(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 5000);
        $organiser = User::factory()->create(['name' => 'Kamala Silva']);
        $activity = Activity::factory()->create(['name' => 'Lunch']);
        $activity->organisers()->attach($organiser);

        $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($organiser->id, 2500, ['activity_id' => $activity->id]),
        )->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::MainToOrganiser)->sole();

        $this->assertSame($organiser->id, $transfer->to_user_id);
        $this->assertSame('Kamala Silva', $transfer->to_user_name);
        $this->assertSame($activity->id, $transfer->activity_id);
        $this->assertNull($transfer->batch_id);
    }

    #[Test]
    public function test_rejects_an_organiser_payment_without_an_activity(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 5000);
        $organiser = User::factory()->create();
        Activity::factory()->create()->organisers()->attach($organiser);

        $response = $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($organiser->id, 1000),
        );

        $response->assertSessionHasErrors(['activity_id' => 'Choose an activity that this organiser is organising.']);
        $this->assertSame(0, FundTransfer::query()->whereIn('direction', FundTransferDirection::mainOutflows())->count());
    }

    #[Test]
    public function test_rejects_a_recipient_who_is_neither_batch_treasurer_nor_organiser(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 5000);

        $response = $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload(User::factory()->create()->id, 1000),
        );

        $response->assertSessionHasErrors(['to_user_id' => 'Choose a batch treasurer or an organiser.']);
        $this->assertSame(0, FundTransfer::query()->whereIn('direction', FundTransferDirection::mainOutflows())->count());
    }

    #[Test]
    public function test_rejects_an_amount_above_the_main_treasury_balance(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 1000);
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $response = $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($batchTreasurer->id, 1000.01),
        );

        $response->assertSessionHasErrors(['amount' => 'This amount is more than the Main Treasury balance in hand.']);
        $this->assertSame(0, FundTransfer::query()->whereIn('direction', FundTransferDirection::mainOutflows())->count());
    }

    #[Test]
    public function test_pending_outgoing_money_reduces_the_amount_that_can_be_sent(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 5000);

        $firstBatch = Batch::factory()->create();
        $firstTreasurer = User::factory()->admin()->create(['batch_id' => $firstBatch->id]);

        $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($firstTreasurer->id, 4000),
        )->assertSessionHasNoErrors();

        $secondBatch = Batch::factory()->create();
        $secondTreasurer = User::factory()->admin()->create(['batch_id' => $secondBatch->id]);

        $response = $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($secondTreasurer->id, 2000),
        );

        $response->assertSessionHasErrors(['amount' => 'This amount is more than the Main Treasury balance in hand.']);
        $this->assertSame(1, FundTransfer::query()->whereIn('direction', FundTransferDirection::mainOutflows())->count());
    }

    #[Test]
    public function test_main_treasurer_can_fund_an_activity_they_organise(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 10000);

        $activity = Activity::factory()->create(['budget_amount' => 5000]);
        $activity->organisers()->attach($mainTreasurer);

        $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($mainTreasurer->id, 5000, ['activity_id' => $activity->id]),
        )->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::MainToOrganiser)->sole();

        $this->assertSame($mainTreasurer->id, $transfer->to_user_id);
        $this->assertSame($activity->id, $transfer->activity_id);
        $this->assertNull($transfer->batch_id);

        $this->assertSame(5000.0, app(FundTransferService::class)->mainBalanceInHand());
        $this->assertSame(5000.0, app(FundTransferService::class)->forActivity($activity, $mainTreasurer)['available']);
    }

    #[Test]
    public function test_main_treasurer_cannot_send_to_themselves_for_an_activity_they_do_not_organise(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 10000);

        $activity = Activity::factory()->create(['budget_amount' => 5000]);

        $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($mainTreasurer->id, 1000, ['activity_id' => $activity->id]),
        )->assertSessionHasErrors(['to_user_id' => 'Choose an activity you organise to send money to yourself.']);

        $this->assertSame(0, FundTransfer::query()->whereIn('direction', FundTransferDirection::mainOutflows())->count());
    }

    #[Test]
    public function test_activity_money_goes_to_the_activity_even_when_the_organiser_also_holds_a_batch(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 5000);

        $batch = Batch::factory()->create();
        $dualUser = User::factory()->admin()->create([
            'batch_id' => $batch->id,
            'name' => 'Dual Organiser',
        ]);

        $activity = Activity::factory()->create(['budget_amount' => 2500]);
        $activity->organisers()->attach($dualUser);

        $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($dualUser->id, 2500, ['activity_id' => $activity->id]),
        )->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::MainToOrganiser)->sole();

        $this->assertSame($activity->id, $transfer->activity_id);
        $this->assertNull($transfer->batch_id);
    }

    #[Test]
    public function test_batch_treasurer_confirms_money_received_from_the_main_treasurer(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 3000);
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($batchTreasurer->id, 1500),
        )->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::MainToBatch)->sole();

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

        $response->assertOk();
        $response->assertViewHas('handovers', fn (array $handovers): bool => $handovers['received'] === 1500.0
            && $handovers['inHand'] === 1500.0
            && $handovers['incoming']->contains($transfer->fresh()));
        $this->assertSame(FundTransferStatus::Confirmed, $transfer->fresh()->status);
    }

    #[Test]
    public function test_regular_user_cannot_send_money_from_the_main_treasury(): void
    {
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $response = $this->actingAs(User::factory()->create())->post(
            route('fund-transfers.main.store'),
            $this->payload($batchTreasurer->id, 1000),
        );

        $response->assertForbidden();
        $this->assertSame(0, FundTransfer::query()->count());
    }

    #[Test]
    public function test_main_treasurer_cancels_a_pending_payment(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 5000);
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($batchTreasurer->id, 2000),
        )->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::MainToBatch)->sole();

        $response = $this->actingAs($mainTreasurer)->post(route('fund-transfers.cancel', $transfer));

        $response->assertRedirect(route('treasury.index', ['section' => 'handovers', 'direction' => 'send']));
        $response->assertSessionHas('status', 'Handover cancelled.');
        $this->assertSame(FundTransferStatus::Cancelled, $transfer->fresh()->status);
    }

    #[Test]
    public function test_send_tab_offers_cancel_for_a_pending_main_treasury_handover(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 5000);
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($batchTreasurer->id, 2000),
        )->assertSessionHasNoErrors();

        $response = $this->actingAs($mainTreasurer)->get(route('treasury.index', [
            'section' => 'handovers',
            'direction' => 'send',
        ]));

        $response->assertOk();
        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::MainToBatch)->sole();

        $response->assertSee(route('fund-transfers.cancel', $transfer));
        $response->assertSeeText('Cancel');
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
            'reference' => 'MAIN-1',
            'note' => 'Treasury transfer',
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
