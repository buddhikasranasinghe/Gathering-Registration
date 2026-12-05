<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Operations\Entities\Activity;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use App\Participation\Services\FundTransferService;
use PHPUnit\Framework\Attributes\Test;

final class MainTreasuryCashInHandTest extends TestCase
{
    #[Test]
    public function test_cash_in_hand_is_zero_when_the_main_treasury_has_no_money(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $this->assertSame(0.0, $this->cashInHand($mainTreasurer));
    }

    #[Test]
    public function test_cash_in_hand_counts_confirmed_money_from_a_batch(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->recordIncoming($mainTreasurer, 5000, FundTransferStatus::Confirmed);

        $this->assertSame(5000.0, $this->cashInHand($mainTreasurer));
    }

    #[Test]
    public function test_cash_in_hand_counts_pending_money_from_a_batch(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->recordIncoming($mainTreasurer, 5000, FundTransferStatus::Pending);

        $this->assertSame(5000.0, $this->cashInHand($mainTreasurer));
    }

    #[Test]
    public function test_cash_in_hand_adds_confirmed_and_pending_money_from_batches(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->recordIncoming($mainTreasurer, 5000, FundTransferStatus::Confirmed);
        $this->recordIncoming($mainTreasurer, 3000, FundTransferStatus::Pending);

        $this->assertSame(8000.0, $this->cashInHand($mainTreasurer));
    }

    #[Test]
    public function test_cash_in_hand_reduces_immediately_when_money_is_sent_to_an_organiser(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->recordIncoming($mainTreasurer, 10000, FundTransferStatus::Confirmed);

        $organiser = User::factory()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);

        $this->recordOutgoing($mainTreasurer, $organiser, $activity, 5000, FundTransferStatus::Pending);

        $this->assertSame(5000.0, $this->cashInHand($mainTreasurer));
    }

    #[Test]
    public function test_cash_in_hand_reduces_by_the_sent_amount_only(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->recordIncoming($mainTreasurer, 10000, FundTransferStatus::Confirmed);

        $organiser = User::factory()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);

        $this->recordOutgoing($mainTreasurer, $organiser, $activity, 3000, FundTransferStatus::Pending);

        $this->assertSame(7000.0, $this->cashInHand($mainTreasurer));
    }

    #[Test]
    public function test_cash_in_hand_adds_money_returned_by_an_organiser_before_confirmation(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->recordIncoming($mainTreasurer, 5000, FundTransferStatus::Confirmed);

        $organiser = User::factory()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);

        $this->recordReturn($organiser, $mainTreasurer, $activity, 2000, FundTransferStatus::Pending);

        $this->assertSame(7000.0, $this->cashInHand($mainTreasurer));
    }

    #[Test]
    public function test_cash_in_hand_does_not_include_activity_money_the_main_treasurer_organises(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->recordIncoming($mainTreasurer, 10000, FundTransferStatus::Confirmed);

        $activity = Activity::factory()->create();
        $activity->organisers()->attach($mainTreasurer);

        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $this->record(
            from: $batchTreasurer,
            to: $mainTreasurer,
            direction: FundTransferDirection::BatchToOrganiser,
            amount: 3000,
            status: FundTransferStatus::Pending,
            batch: $batch,
            activity: $activity,
        );

        $this->assertSame(10000.0, $this->cashInHand($mainTreasurer));
    }

    #[Test]
    public function test_cash_in_hand_does_not_include_a_batch_the_main_treasurer_also_holds(): void
    {
        $batch = Batch::factory()->create();
        $mainTreasurer = User::factory()->create(['batch_id' => $batch->id]);
        $mainTreasurer->assignRoles([UserRole::MainTreasurer, UserRole::Admin]);

        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => '5000.00']);

        $this->assertSame(0.0, $this->cashInHand($mainTreasurer));
    }

    #[Test]
    public function test_cash_held_shows_gross_reserved_and_available_amounts(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $participant = Participant::factory()->create([
            'batch_id' => $batch->id,
            'attendance_status' => AttendanceStatus::Tentative,
        ]);
        Payment::factory()->for($participant)->create(['amount' => 4000]);

        $this->record(
            from: $batchTreasurer,
            to: $mainTreasurer,
            direction: FundTransferDirection::BatchToMain,
            amount: 4000,
            status: FundTransferStatus::Pending,
            batch: $batch,
        );

        $cash = app(FundTransferService::class)->cashHeldBy($mainTreasurer);

        $this->assertSame(4000.0, $cash['gross']);
        $this->assertSame(4000.0, $cash['reserve']);
        $this->assertSame(0.0, $cash['available']);
        $this->assertSame(0.0, $cash['total']);
    }

    #[Test]
    public function test_rejected_and_cancelled_transfers_are_never_counted(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->recordIncoming($mainTreasurer, 5000, FundTransferStatus::Confirmed);
        $this->recordIncoming($mainTreasurer, 3000, FundTransferStatus::Rejected);
        $this->recordIncoming($mainTreasurer, 2000, FundTransferStatus::Cancelled);

        $this->assertSame(5000.0, $this->cashInHand($mainTreasurer));
    }

    private function cashInHand(User $user): float
    {
        return app(FundTransferService::class)->cashHeldBy($user)['total'];
    }

    private function recordIncoming(User $mainTreasurer, float $amount, FundTransferStatus $status): FundTransfer
    {
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        return $this->record(
            from: $batchTreasurer,
            to: $mainTreasurer,
            direction: FundTransferDirection::BatchToMain,
            amount: $amount,
            status: $status,
            batch: $batch,
        );
    }

    private function recordOutgoing(
        User $mainTreasurer,
        User $organiser,
        Activity $activity,
        float $amount,
        FundTransferStatus $status,
    ): FundTransfer {
        return $this->record(
            from: $mainTreasurer,
            to: $organiser,
            direction: FundTransferDirection::MainToOrganiser,
            amount: $amount,
            status: $status,
            activity: $activity,
        );
    }

    private function recordReturn(
        User $organiser,
        User $mainTreasurer,
        Activity $activity,
        float $amount,
        FundTransferStatus $status,
    ): FundTransfer {
        return $this->record(
            from: $organiser,
            to: $mainTreasurer,
            direction: FundTransferDirection::OrganiserToMain,
            amount: $amount,
            status: $status,
            activity: $activity,
        );
    }

    private function record(
        User $from,
        User $to,
        FundTransferDirection $direction,
        float $amount,
        FundTransferStatus $status,
        ?Batch $batch = null,
        ?Activity $activity = null,
    ): FundTransfer {
        return FundTransfer::factory()->create([
            'batch_id' => $batch?->getKey(),
            'activity_id' => $activity?->getKey(),
            'direction' => $direction,
            'from_user_id' => $from->getKey(),
            'from_user_name' => $from->name,
            'to_user_id' => $to->getKey(),
            'to_user_name' => $to->name,
            'amount' => $amount,
            'status' => $status,
        ]);
    }
}
