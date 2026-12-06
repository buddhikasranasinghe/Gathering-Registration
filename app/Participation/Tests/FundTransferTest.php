<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Audit\Entities\AuditLog;
use App\Foundation\Tests\TestCase;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Operations\Entities\Activity;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferMethod;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use App\Participation\Services\FundTransferService;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class FundTransferTest extends TestCase
{
    #[Test]
    public function test_batch_treasurer_records_a_handover_to_the_main_treasurer(): void
    {
        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create(['name' => 'Nimal Perera']);

        $response = $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, '3000.00'),
        );

        $response->assertRedirect(route('treasury.batches.show', [
            'batch' => $batch,
            'section' => 'handovers',
            'direction' => 'send',
        ]));
        $response->assertSessionHas('status', 'Handover recorded. The recipient must confirm it.');

        $transfer = FundTransfer::query()->sole();

        $this->assertSame($batch->id, $transfer->batch_id);
        $this->assertSame($treasurer->id, $transfer->from_user_id);
        $this->assertSame($treasurer->name, $transfer->from_user_name);
        $this->assertSame($recipient->id, $transfer->to_user_id);
        $this->assertSame('Nimal Perera', $transfer->to_user_name);
        $this->assertSame('3000.00', $transfer->amount);
        $this->assertSame(FundTransferMethod::Cash, $transfer->method);
        $this->assertSame(FundTransferStatus::Pending, $transfer->status);
        $this->assertSame('REF-1', $transfer->reference);
        $this->assertSame('2026-11-28', $transfer->handed_over_at->toDateString());
    }

    #[Test]
    public function test_an_organiser_can_receive_a_handover(): void
    {
        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $organiser = User::factory()->create(['name' => 'Kamala Silva']);
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);

        $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($organiser->id, 2500, ['activity_id' => $activity->id]),
        )->assertRedirect();

        $transfer = FundTransfer::query()->sole();

        $this->assertSame($organiser->id, $transfer->to_user_id);
        $this->assertSame('Kamala Silva', $transfer->to_user_name);
    }

    #[Test]
    public function test_rejects_a_recipient_who_is_neither_treasurer_nor_organiser(): void
    {
        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $regularUser = User::factory()->create();

        $response = $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($regularUser->id, 1000),
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors(['to_user_id' => 'Choose the Main Treasurer or an organiser.']);
        $this->assertSame(0, FundTransfer::query()->count());
    }

    #[Test]
    public function test_rejects_a_handover_to_the_sender(): void
    {
        [$batch] = $this->batchWithCollection(5000);
        $treasurer = User::factory()->mainTreasurer()->create();

        $response = $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($treasurer->id, 1000),
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors(['to_user_id' => 'You cannot hand money over to yourself.']);
        $this->assertSame(0, FundTransfer::query()->count());
    }

    #[Test]
    public function test_rejects_a_handover_above_the_batch_balance_in_hand(): void
    {
        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create();

        $response = $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, 5000.01),
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors(['amount' => 'This amount is more than the batch balance in hand.']);
        $this->assertSame(0, FundTransfer::query()->count());
    }

    #[Test]
    public function test_rejects_invalid_handover_details(): void
    {
        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create();

        $response = $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, 1000, [
                'amount' => '0',
                'method' => 'cheque',
                'handed_over_at' => '28-11-2026',
            ]),
        );

        $response->assertSessionHasErrors(['amount', 'method', 'handed_over_at']);
        $this->assertSame(0, FundTransfer::query()->count());
    }

    #[Test]
    public function test_balance_in_hand_excludes_confirmed_handovers(): void
    {
        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create();
        FundTransfer::factory()->for($batch)->for($treasurer, 'fromUser')->create([
            'to_user_id' => $recipient->id,
            'amount' => 2000,
            'status' => FundTransferStatus::Confirmed,
        ]);

        $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, 3000.01),
        )->assertSessionHasErrors('amount');

        $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, 3000),
        )->assertSessionHasNoErrors();

        $this->assertSame(1, FundTransfer::query()->where('status', FundTransferStatus::Pending)->count());
    }

    #[Test]
    public function test_batch_treasurer_cannot_record_a_handover_for_another_batch(): void
    {
        [$batch] = $this->batchWithCollection(5000);
        $treasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);
        $otherBatch = Batch::factory()->create();
        $recipient = User::factory()->mainTreasurer()->create();

        $response = $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $otherBatch),
            $this->payload($recipient->id, 1000),
        );

        $response->assertNotFound();
        $this->assertSame(0, FundTransfer::query()->count());
    }

    #[Test]
    public function test_regular_user_cannot_record_a_handover(): void
    {
        [$batch] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create();

        $response = $this->actingAs(User::factory()->create())->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, 1000),
        );

        $response->assertForbidden();
        $this->assertSame(0, FundTransfer::query()->count());
    }

    #[Test]
    public function test_guest_is_redirected_when_recording_a_handover(): void
    {
        [$batch] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create();

        $response = $this->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, 1000),
        );

        $response->assertRedirect(route('login'));
        $this->assertSame(0, FundTransfer::query()->count());
    }

    #[Test]
    public function test_recipient_confirms_a_handover(): void
    {
        $transfer = FundTransfer::factory()->create([
            'to_user_id' => User::factory()->mainTreasurer()->create(['name' => 'Nimal Perera']),
            'to_user_name' => 'Nimal Perera',
        ]);
        $recipient = $transfer->toUser;

        $response = $this->actingAs($recipient)->post(route('fund-transfers.confirm', $transfer));

        $response->assertRedirect(route('treasury.index', ['section' => 'handovers', 'direction' => 'receive']));
        $response->assertSessionHas('status', 'Handover confirmed.');

        $saved = $transfer->fresh();

        $this->assertSame(FundTransferStatus::Confirmed, $saved->status);
        $this->assertSame($recipient->id, $saved->confirmed_by);
        $this->assertNotNull($saved->confirmed_at);
    }

    #[Test]
    public function test_non_recipient_cannot_confirm_a_handover(): void
    {
        $transfer = FundTransfer::factory()->create();

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->post(route('fund-transfers.confirm', $transfer));

        $response->assertForbidden();
        $this->assertSame(FundTransferStatus::Pending, $transfer->fresh()->status);
    }

    #[Test]
    public function test_a_confirmed_handover_cannot_be_confirmed_again(): void
    {
        $transfer = FundTransfer::factory()->confirmed()->create([
            'to_user_id' => User::factory()->mainTreasurer()->create(),
        ]);

        $response = $this->actingAs($transfer->toUser)->post(route('fund-transfers.confirm', $transfer));

        $response->assertStatus(422);
        $this->assertSame(FundTransferStatus::Confirmed, $transfer->fresh()->status);
    }

    #[Test]
    public function test_recipient_rejects_a_handover(): void
    {
        $transfer = FundTransfer::factory()->create([
            'to_user_id' => User::factory()->mainTreasurer()->create(),
        ]);

        $response = $this->actingAs($transfer->toUser)->post(route('fund-transfers.reject', $transfer));

        $response->assertRedirect(route('treasury.index', ['section' => 'handovers', 'direction' => 'receive']));
        $response->assertSessionHas('status', 'Handover rejected.');
        $this->assertSame(FundTransferStatus::Rejected, $transfer->fresh()->status);
    }

    #[Test]
    public function test_sender_cancels_a_pending_handover(): void
    {
        $transfer = FundTransfer::factory()->create();

        $response = $this->actingAs($transfer->fromUser)->post(route('fund-transfers.cancel', $transfer));

        $response->assertRedirect(route('treasury.batches.show', [
            'batch' => $transfer->batch_id,
            'section' => 'handovers',
            'direction' => 'send',
        ]));
        $response->assertSessionHas('status', 'Handover cancelled.');
        $this->assertSame(FundTransferStatus::Cancelled, $transfer->fresh()->status);
    }

    #[Test]
    public function test_non_sender_cannot_cancel_a_handover(): void
    {
        $transfer = FundTransfer::factory()->create();

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->post(route('fund-transfers.cancel', $transfer));

        $response->assertForbidden();
        $this->assertSame(FundTransferStatus::Pending, $transfer->fresh()->status);
    }

    #[Test]
    public function test_a_finished_handover_cannot_be_changed(): void
    {
        $transfer = FundTransfer::factory()->confirmed()->create();
        $transfer->note = 'Changed after confirmation.';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('A finished handover cannot be changed.');

        $transfer->save();
    }

    #[Test]
    public function test_handovers_cannot_be_deleted(): void
    {
        $transfer = FundTransfer::factory()->create();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Handovers cannot be deleted.');

        $transfer->delete();
    }

    #[Test]
    public function test_creation_and_confirmation_are_written_to_the_audit_log(): void
    {
        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create();

        $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, 1000),
        );

        $transfer = FundTransfer::query()->sole();

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => FundTransfer::class,
            'subject_id' => $transfer->id,
            'description' => 'created',
        ]);

        $this->actingAs($recipient)->post(route('fund-transfers.confirm', $transfer));

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => FundTransfer::class,
            'subject_id' => $transfer->id,
            'description' => 'updated',
        ]);

        $this->assertSame(2, AuditLog::query()->where('subject_type', FundTransfer::class)->count());
    }

    #[Test]
    public function test_batch_treasury_shows_handover_totals_form_and_history(): void
    {
        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create(['name' => 'Nimal Perera']);
        FundTransfer::factory()->for($batch)->for($treasurer, 'fromUser')->create([
            'to_user_id' => $recipient->id,
            'amount' => 2000,
            'status' => FundTransferStatus::Confirmed,
        ]);
        FundTransfer::factory()->for($batch)->for($treasurer, 'fromUser')->create([
            'to_user_id' => $recipient->id,
            'amount' => 500,
        ]);

        $response = $this->actingAs($treasurer)
            ->get(route('treasury.batches.show', ['batch' => $batch, 'section' => 'handovers']));

        $response->assertOk();
        $response->assertSeeText('Record handover');
        $response->assertSeeText('Nimal Perera');
        $response->assertSeeText('Handover history');
        $response->assertViewHas('handovers', fn (array $handovers): bool => $handovers['collected'] === 5000.0
            && $handovers['handedOver'] === 2500.0
            && $handovers['pending'] === 500.0
            && $handovers['inHand'] === 2500.0
            && $handovers['history']->count() === 2);
    }

    #[Test]
    public function test_global_treasury_shows_handover_columns_and_pending_handovers(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create(['name' => 'Forty']);
        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => '5000.00']);
        $recipient = User::factory()->mainTreasurer()->create(['name' => 'Nimal Perera']);
        $sender = User::factory()->admin()->create(['batch_id' => $batch->id]);
        FundTransfer::factory()->for($batch)->for($sender, 'fromUser')->create([
            'to_user_id' => $recipient->id,
            'amount' => 2000,
            'status' => FundTransferStatus::Confirmed,
        ]);
        $pending = FundTransfer::factory()->for($batch)->for($sender, 'fromUser')->create([
            'to_user_id' => $recipient->id,
            'amount' => 500,
        ]);

        $response = $this->actingAs($recipient)
            ->get(route('treasury.index', ['section' => 'handovers', 'direction' => 'receive']));

        $response->assertOk();
        $response->assertSeeText('Received by Main Treasurer');
        $response->assertSeeText('Sent by batches');
        $response->assertSeeText('Pending handovers');
        $response->assertViewHas('handovers', fn (array $handovers): bool => $handovers['totals']['handedOver'] === 2500.0
            && $handovers['totals']['pending'] === 500.0
            && $handovers['totals']['inHand'] === 2500.0
            && $handovers['pending']->contains($pending));
        $response->assertViewHas('batches', fn ($batches): bool => $batches->firstWhere('name', 'Forty')['handedOver'] === 2500.0
            && $batches->firstWhere('name', 'Forty')['inHand'] === 2500.0);
    }

    #[Test]
    public function test_organiser_sees_pending_money_in_operations_and_can_confirm_it(): void
    {
        $organiser = User::factory()->create(['name' => 'Kamala Silva']);
        Activity::factory()->create()->organisers()->attach($organiser);
        $transfer = FundTransfer::factory()->create([
            'to_user_id' => $organiser->id,
            'to_user_name' => 'Kamala Silva',
            'amount' => 750,
        ]);

        $response = $this->actingAs($organiser)->get(route('operations.activities.index'));

        $response->assertOk();
        $response->assertSeeText('Money sent to you');
        $response->assertSeeText('Kamala Silva');
        $response->assertSeeText('750.00');
        $response->assertViewHas('incomingTransfers', fn ($transfers): bool => $transfers->contains($transfer));

        $this->post(route('fund-transfers.confirm', $transfer))
            ->assertRedirect(route('operations.activities.index'));

        $this->assertSame(FundTransferStatus::Confirmed, $transfer->fresh()->status);
    }

    #[Test]
    public function test_escapes_reference_and_note_in_the_handover_history(): void
    {
        [$batch, $treasurer] = $this->batchWithCollection(5000);
        FundTransfer::factory()->for($batch)->for($treasurer, 'fromUser')->create([
            'reference' => '<script>alert("reference")</script>',
            'note' => '<script>alert("note")</script>',
        ]);

        $response = $this->actingAs($treasurer)->get(route('treasury.batches.show', $batch));

        $response->assertOk();
        $response->assertDontSee('<script>alert("reference")</script>', false);
        $response->assertDontSee('<script>alert("note")</script>', false);
    }

    #[Test]
    public function test_a_batch_treasurer_who_is_also_main_treasurer_can_hand_over_to_themselves(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create();
        $dual = User::factory()->mainTreasurer()->create([
            'batch_id' => $batch->id,
            'name' => 'K T S Fernando',
        ]);
        $dual->assignRoles([UserRole::MainTreasurer, UserRole::Admin]);

        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => 5000]);

        $response = $this->actingAs($dual)
            ->withSession(['active_duty' => Duty::BatchTreasurer->value])
            ->post(route('fund-transfers.store', $batch), $this->payload($dual->id, 3000));

        $response->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->sole();

        $this->assertSame($dual->id, $transfer->from_user_id);
        $this->assertSame($dual->id, $transfer->to_user_id);
        $this->assertSame(FundTransferDirection::BatchToMain, $transfer->direction);
        $this->assertSame(FundTransferStatus::Pending, $transfer->status);

        $page = $this->actingAs($dual)
            ->withSession(['active_duty' => Duty::BatchTreasurer->value])
            ->get(route('treasury.batches.show', [
                'batch' => $batch,
                'section' => 'handovers',
                'direction' => 'send',
            ]));

        $page->assertOk();
        $page->assertSee(route('fund-transfers.cancel', $transfer), false);
        $page->assertDontSee(route('fund-transfers.confirm', $transfer), false);
    }

    #[Test]
    public function test_the_self_recipient_is_listed_under_the_batch_treasurer_duty(): void
    {
        $batch = Batch::factory()->create();
        $dual = User::factory()->mainTreasurer()->create(['batch_id' => $batch->id]);
        $dual->assignRoles([UserRole::MainTreasurer, UserRole::Admin]);

        $response = $this->actingAs($dual)
            ->withSession(['active_duty' => Duty::BatchTreasurer->value])
            ->get(route('treasury.batches.show', ['batch' => $batch, 'section' => 'handovers']));

        $response->assertOk();
        $response->assertViewHas('recipients', fn ($recipients): bool => $recipients->contains($dual));
    }

    #[Test]
    public function test_a_batch_treasurer_cannot_hand_over_to_themselves_under_the_main_treasurer_duty(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create();
        $dual = User::factory()->mainTreasurer()->create(['batch_id' => $batch->id]);
        $dual->assignRoles([UserRole::MainTreasurer, UserRole::Admin]);

        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => 5000]);

        $response = $this->actingAs($dual)
            ->withSession(['active_duty' => Duty::MainTreasurer->value])
            ->post(route('fund-transfers.store', $batch), $this->payload($dual->id, 3000));

        $response->assertSessionHasErrors(['to_user_id' => 'You cannot hand money over to yourself.']);
        $this->assertSame(0, FundTransfer::query()->count());
    }

    #[Test]
    public function test_the_same_user_confirms_their_own_handover_as_main_treasurer(): void
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create();
        $dual = User::factory()->mainTreasurer()->create(['batch_id' => $batch->id]);
        $dual->assignRoles([UserRole::MainTreasurer, UserRole::Admin]);

        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => 5000]);

        $this->actingAs($dual)
            ->withSession(['active_duty' => Duty::BatchTreasurer->value])
            ->post(route('fund-transfers.store', $batch), $this->payload($dual->id, 3000))
            ->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->sole();

        $this->actingAs($dual)
            ->withSession(['active_duty' => Duty::MainTreasurer->value])
            ->post(route('fund-transfers.confirm', $transfer))
            ->assertRedirect(route('treasury.index', ['section' => 'handovers', 'direction' => 'send']))
            ->assertSessionHas('status', 'Handover confirmed.');

        $this->assertSame(FundTransferStatus::Confirmed, $transfer->fresh()->status);
        $this->assertSame($dual->id, $transfer->fresh()->confirmed_by);

        $overview = app(FundTransferService::class)->overview(collect());

        $this->assertSame(3000.0, $overview['totals']['receivedFromBatches']);
    }

    /**
     * @return array{Batch, User}
     */
    private function batchWithCollection(float|string $amount): array
    {
        config()->set('tickets.price_per_person', 4000);

        $batch = Batch::factory()->create();
        $treasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);
        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => $amount]);

        return [$batch, $treasurer];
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
            'reference' => 'REF-1',
            'note' => 'Hand delivered',
            ...$overrides,
        ];
    }
}
