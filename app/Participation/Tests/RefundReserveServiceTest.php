<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferMethod;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use App\Participation\Services\FundTransferService;
use App\Participation\Services\RefundReserveService;
use PHPUnit\Framework\Attributes\Test;

final class RefundReserveServiceTest extends TestCase
{
    #[Test]
    public function test_reserve_stays_with_the_batch_until_its_money_is_handed_over(): void
    {
        [$batch, $treasurer] = $this->batchWithTentativePayment(4000);
        $recipient = User::factory()->mainTreasurer()->create();

        $this->assertSame(4000.0, app(RefundReserveService::class)->forBatch($batch));
        $this->assertSame(0.0, app(FundTransferService::class)->usableBalanceInHand($batch));

        $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->getKey(), 0.01),
        )->assertSessionHasErrors(['amount' => 'This amount is more than the batch balance in hand.']);

        $this->assertSame(0, FundTransfer::query()->count());
    }

    #[Test]
    public function test_confirmed_batch_to_main_handover_moves_the_reserve_to_the_main_treasurer(): void
    {
        [$batch, $treasurer] = $this->batchWithTentativePayment(4000);
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $this->confirmedTransfer($batch, $treasurer, $mainTreasurer, 4000, FundTransferDirection::BatchToMain);

        $this->assertSame(0.0, app(RefundReserveService::class)->forBatch($batch));
        $this->assertSame(4000.0, app(RefundReserveService::class)->forMain());
        $this->assertSame(4000.0, app(FundTransferService::class)->mainBalanceInHand());
        $this->assertSame(0.0, app(FundTransferService::class)->usableMainBalanceInHand());

        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($batchTreasurer->getKey(), 0.01),
        )->assertSessionHasErrors(['amount' => 'This amount is more than the Main Treasury balance in hand.']);
    }

    #[Test]
    public function test_confirmed_batch_to_organiser_handover_moves_the_reserve_to_the_activity(): void
    {
        [$batch, $treasurer, $participant] = $this->batchWithTentativePayment(4000);
        $organiser = User::factory()->create();
        $activity = Activity::factory()->completed()->create();
        $activity->organisers()->attach($organiser);

        $this->confirmedTransfer(
            $batch,
            $treasurer,
            $organiser,
            4000,
            FundTransferDirection::BatchToOrganiser,
            $activity,
        );

        $this->assertSame(0.0, app(RefundReserveService::class)->forBatch($batch));
        $this->assertSame(4000.0, app(RefundReserveService::class)->forActivity($activity, $organiser));

        $funds = app(FundTransferService::class)->forActivity($activity, $organiser);

        $this->assertSame(4000.0, $funds['available']);
        $this->assertSame(4000.0, $funds['reserve']);
        $this->assertSame(0.0, $funds['usable']);

        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $this->actingAs($organiser)->post(
            route('operations.activities.returns.store', $activity),
            $this->payload($mainTreasurer->getKey(), 0.01),
        )->assertSessionHasErrors(['amount' => 'This amount is more than the balance available for this activity.']);

        $participant->update(['attendance_status' => AttendanceStatus::Attending]);

        $this->assertSame(0.0, app(RefundReserveService::class)->forActivity($activity, $organiser));
        $this->assertSame(4000.0, app(FundTransferService::class)->forActivity($activity, $organiser)['usable']);
    }

    #[Test]
    public function test_confirmed_organiser_return_moves_the_reserve_back_to_the_batch(): void
    {
        [$sourceBatch, $sourceTreasurer] = $this->batchWithTentativePayment(4000);
        $organiser = User::factory()->create();
        $activity = Activity::factory()->completed()->create();
        $activity->organisers()->attach($organiser);

        $this->confirmedTransfer(
            $sourceBatch,
            $sourceTreasurer,
            $organiser,
            4000,
            FundTransferDirection::BatchToOrganiser,
            $activity,
        );

        $destinationBatch = Batch::factory()->create();
        $destinationTreasurer = User::factory()->admin()->create(['batch_id' => $destinationBatch->id]);

        $this->confirmedTransfer(
            $destinationBatch,
            $organiser,
            $destinationTreasurer,
            4000,
            FundTransferDirection::OrganiserToBatch,
            $activity,
        );

        $this->assertSame(0.0, app(RefundReserveService::class)->forBatch($sourceBatch));
        $this->assertSame(0.0, app(RefundReserveService::class)->forActivity($activity, $organiser));
        $this->assertSame(4000.0, app(RefundReserveService::class)->forBatch($destinationBatch));

        $handovers = app(FundTransferService::class)->forBatch($destinationBatch);

        $this->assertSame(4000.0, $handovers['inHand']);
        $this->assertSame(4000.0, $handovers['reserve']);
        $this->assertSame(0.0, $handovers['usableInHand']);

        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $this->actingAs($destinationTreasurer)->post(
            route('fund-transfers.store', $destinationBatch),
            $this->payload($mainTreasurer->getKey(), 0.01),
        )->assertSessionHasErrors(['amount' => 'This amount is more than the batch balance in hand.']);
    }

    #[Test]
    public function test_overview_separates_gross_collections_from_reserved_and_usable_money(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => 'Forty']);
        $participant = Participant::factory()->create([
            'batch_id' => $batch->id,
            'attendance_status' => AttendanceStatus::Tentative,
        ]);
        Payment::factory()->for($participant)->create(['amount' => '4000.00']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())->get(route('treasury.index'));

        $response->assertOk();
        $response->assertSeeText('Refundable');
        $response->assertSeeText('Kept aside, not usable');
        $response->assertSeeText('Held by batches, organisers, and pending approvals');
        $response->assertViewHas('totals', fn (array $totals): bool => $totals['collected'] === 4000.0
            && $totals['refundable'] === 4000.0
            && $totals['refundDue'] === 1);
        $response->assertViewHas('handovers', fn (array $handovers): bool => $handovers['totals']['inHand'] === 4000.0
            && $handovers['totals']['reserve'] === 4000.0
            && $handovers['totals']['usableInHand'] === 0.0);
        $response->assertViewHas('funds', fn (array $funds): bool => $funds['totals']['cashBalance'] === 0.0);
    }

    #[Test]
    public function test_pending_handover_leaves_the_batch_and_counts_for_the_main_treasurer(): void
    {
        [$batch, $treasurer] = $this->batchWithTentativePayment(4000);
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        FundTransfer::factory()
            ->for($batch)
            ->for($treasurer, 'fromUser')
            ->create([
                'direction' => FundTransferDirection::BatchToMain,
                'to_user_id' => $mainTreasurer->getKey(),
                'to_user_name' => $mainTreasurer->name,
                'amount' => 4000,
                'status' => FundTransferStatus::Pending,
            ]);

        $this->assertSame(0.0, app(RefundReserveService::class)->forBatch($batch));
        $this->assertSame(4000.0, app(RefundReserveService::class)->forMain());
        $this->assertSame(0.0, app(FundTransferService::class)->forBatch($batch)['inHand']);
        $this->assertSame(4000.0, app(FundTransferService::class)->mainBalanceInHand());
        $this->assertSame(0.0, app(FundTransferService::class)->usableMainBalanceInHand());
    }

    /**
     * @return array{Batch, User, Participant}
     */
    private function batchWithTentativePayment(float $amount): array
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create();
        $treasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);
        $participant = Participant::factory()->create([
            'batch_id' => $batch->id,
            'attendance_status' => AttendanceStatus::Tentative,
        ]);
        Payment::factory()->for($participant)->create(['amount' => $amount]);

        return [$batch, $treasurer, $participant];
    }

    private function confirmedTransfer(
        Batch $batch,
        User $from,
        User $to,
        float $amount,
        FundTransferDirection $direction,
        ?Activity $activity = null,
    ): FundTransfer {
        return FundTransfer::factory()
            ->for($batch)
            ->for($from, 'fromUser')
            ->confirmed()
            ->create([
                'activity_id' => $activity?->getKey(),
                'direction' => $direction,
                'to_user_id' => $to->getKey(),
                'to_user_name' => $to->name,
                'amount' => $amount,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $toUserId, float $amount): array
    {
        return [
            'to_user_id' => $toUserId,
            'amount' => $amount,
            'method' => FundTransferMethod::Cash->value,
            'handed_over_at' => '2026-11-28',
            'reference' => 'RESERVE-1',
            'note' => 'Reserve check',
        ];
    }
}
