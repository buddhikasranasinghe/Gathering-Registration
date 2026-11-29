<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferMethod;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;

final class FundTransferReceiptTest extends TestCase
{
    #[Test]
    public function test_batch_treasurer_stores_a_bank_transfer_receipt(): void
    {
        Storage::fake('local');

        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create();
        $receipt = UploadedFile::fake()->create('receipt.pdf', 64, 'application/pdf');

        $response = $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, 1000, [
                'method' => FundTransferMethod::BankTransfer->value,
                'receipt' => $receipt,
            ]),
        );

        $response->assertRedirect(route('treasury.batches.show', [
            'batch' => $batch,
            'section' => 'handovers',
            'direction' => 'send',
        ]));
        $response->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('reference', 'RECEIPT-1')->sole();

        $this->assertStringStartsWith('fund-transfer-receipts/', $transfer->receipt_path);
        $this->assertTrue($transfer->hasReceipt());
        Storage::disk()->assertExists($transfer->receipt_path);
    }

    #[Test]
    public function test_main_treasurer_stores_a_bank_transfer_receipt(): void
    {
        Storage::fake('local');

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 5000);
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);
        $receipt = UploadedFile::fake()->create('receipt.jpg', 64, 'image/jpeg');

        $response = $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($batchTreasurer->id, 1500, [
                'method' => FundTransferMethod::BankTransfer->value,
                'receipt' => $receipt,
            ]),
        );

        $response->assertRedirect(route('treasury.index', [
            'section' => 'handovers',
            'direction' => 'send',
        ]));
        $response->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('reference', 'RECEIPT-1')->sole();

        $this->assertStringStartsWith('fund-transfer-receipts/', $transfer->receipt_path);
        Storage::disk()->assertExists($transfer->receipt_path);
    }

    #[Test]
    public function test_organiser_stores_a_bank_transfer_receipt_when_returning_money(): void
    {
        Storage::fake('local');

        $organiser = User::factory()->create();
        $activity = Activity::factory()->completed()->create();
        $activity->organisers()->attach($organiser);
        $this->receiveMoney($activity, $organiser, 3000);
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $receipt = UploadedFile::fake()->create('receipt.png', 64, 'image/png');

        $response = $this->actingAs($organiser)->post(
            route('operations.activities.returns.store', $activity),
            $this->payload($mainTreasurer->id, 1000, [
                'method' => FundTransferMethod::BankTransfer->value,
                'receipt' => $receipt,
            ]),
        );

        $response->assertRedirect(route('operations.activities.show', $activity));
        $response->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('direction', FundTransferDirection::OrganiserToMain)->sole();

        $this->assertStringStartsWith('fund-transfer-receipts/', $transfer->receipt_path);
        Storage::disk()->assertExists($transfer->receipt_path);
    }

    #[Test]
    public function test_bank_transfer_receipt_is_optional(): void
    {
        Storage::fake('local');

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 5000);
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $response = $this->actingAs($mainTreasurer)->post(
            route('fund-transfers.main.store'),
            $this->payload($batchTreasurer->id, 1500, [
                'method' => FundTransferMethod::BankTransfer->value,
            ]),
        );

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $transfer = FundTransfer::query()->where('reference', 'RECEIPT-1')->sole();

        $this->assertNull($transfer->receipt_path);
        $this->assertFalse($transfer->hasReceipt());
        Storage::disk()->assertEmpty();
    }

    #[Test]
    public function test_rejects_an_unsupported_receipt_format(): void
    {
        Storage::fake('local');

        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create();
        $receipt = UploadedFile::fake()->create('receipt.gif', 64, 'image/gif');

        $response = $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, 1000, [
                'method' => FundTransferMethod::BankTransfer->value,
                'receipt' => $receipt,
            ]),
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'receipt' => 'The receipt field must be a file of type: pdf, jpg, jpeg, png, heic, heif.',
        ]);
        $this->assertSame(0, FundTransfer::query()->count());
        Storage::disk()->assertEmpty();
    }

    #[Test]
    public function test_rejects_a_receipt_larger_than_five_megabytes(): void
    {
        Storage::fake('local');

        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create();
        $receipt = UploadedFile::fake()->create('receipt.pdf', 5121, 'application/pdf');

        $response = $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, 1000, [
                'method' => FundTransferMethod::BankTransfer->value,
                'receipt' => $receipt,
            ]),
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'receipt' => 'The receipt field must not be greater than 5120 kilobytes.',
        ]);
        $this->assertSame(0, FundTransfer::query()->count());
        Storage::disk()->assertEmpty();
    }

    #[Test]
    public function test_a_rejected_transfer_does_not_leave_an_orphaned_receipt(): void
    {
        Storage::fake('local');

        [$batch, $treasurer] = $this->batchWithCollection(5000);
        $recipient = User::factory()->mainTreasurer()->create();
        $receipt = UploadedFile::fake()->create('receipt.pdf', 64, 'application/pdf');

        $response = $this->actingAs($treasurer)->post(
            route('fund-transfers.store', $batch),
            $this->payload($recipient->id, 5000.01, [
                'method' => FundTransferMethod::BankTransfer->value,
                'receipt' => $receipt,
            ]),
        );

        $response->assertRedirect();
        $response->assertSessionHasErrors('amount');
        $this->assertSame(0, FundTransfer::query()->count());
        Storage::disk()->assertEmpty();
    }

    #[Test]
    public function test_main_treasurer_can_view_a_receipt(): void
    {
        Storage::fake('local');

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $transfer = $this->transferWithReceipt($mainTreasurer);

        $response = $this->actingAs($mainTreasurer)->get(route('fund-transfers.receipt', $transfer));

        $response->assertOk();
        $response->assertStreamedContent('receipt contents');
    }

    #[Test]
    public function test_super_admin_can_view_a_receipt(): void
    {
        Storage::fake('local');

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $transfer = $this->transferWithReceipt($mainTreasurer);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('fund-transfers.receipt', $transfer));

        $response->assertOk();
        $response->assertStreamedContent('receipt contents');
    }

    #[Test]
    public function test_batch_treasurer_can_view_a_receipt_for_their_batch(): void
    {
        Storage::fake('local');

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $transfer = $this->transferWithReceipt($mainTreasurer);
        $treasurer = User::factory()->admin()->create(['batch_id' => $transfer->batch_id]);

        $response = $this->actingAs($treasurer)->get(route('fund-transfers.receipt', $transfer));

        $response->assertOk();
        $response->assertStreamedContent('receipt contents');
    }

    #[Test]
    public function test_batch_treasurer_cannot_view_a_receipt_for_another_batch(): void
    {
        Storage::fake('local');

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $transfer = $this->transferWithReceipt($mainTreasurer);
        $otherTreasurer = User::factory()->admin()->create();

        $response = $this->actingAs($otherTreasurer)->get(route('fund-transfers.receipt', $transfer));

        $response->assertForbidden();
    }

    #[Test]
    public function test_organiser_involved_in_the_activity_can_view_a_receipt(): void
    {
        Storage::fake('local');

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $organiser = User::factory()->create();
        $transfer = $this->transferWithReceipt($mainTreasurer, $organiser);

        $response = $this->actingAs($organiser)->get(route('fund-transfers.receipt', $transfer));

        $response->assertOk();
        $response->assertStreamedContent('receipt contents');
    }

    #[Test]
    public function test_unrelated_organiser_cannot_view_a_receipt(): void
    {
        Storage::fake('local');

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $organiser = User::factory()->create();
        $transfer = $this->transferWithReceipt($mainTreasurer, $organiser);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('fund-transfers.receipt', $transfer));

        $response->assertForbidden();
    }

    #[Test]
    public function test_receipt_is_not_available_when_no_file_was_uploaded(): void
    {
        Storage::fake('local');

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $transfer = $this->transferWithReceipt($mainTreasurer);
        $transfer->update(['receipt_path' => null]);

        $response = $this->actingAs($mainTreasurer)->get(route('fund-transfers.receipt', $transfer));

        $response->assertNotFound();
    }

    #[Test]
    public function test_guest_is_redirected_when_downloading_a_receipt(): void
    {
        Storage::fake('local');

        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $transfer = $this->transferWithReceipt($mainTreasurer);

        $response = $this->get(route('fund-transfers.receipt', $transfer));

        $response->assertRedirect(route('login'));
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
            'reference' => 'RECEIPT-1',
            ...$overrides,
        ];
    }

    /**
     * @return array{0: Batch, 1: User}
     */
    private function batchWithCollection(float $amount): array
    {
        $batch = Batch::factory()->create();
        $treasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);
        $participant = Participant::factory()->create(['batch_id' => $batch->id]);
        Payment::factory()->for($participant)->create(['amount' => $amount]);

        return [$batch, $treasurer];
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

    private function transferWithReceipt(User $mainTreasurer, ?User $organiser = null): FundTransfer
    {
        $batch = Batch::factory()->create();
        $treasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);
        $activity = $organiser === null ? null : Activity::factory()->create();
        $activity?->organisers()->attach($organiser);
        $path = 'fund-transfer-receipts/receipt.pdf';

        Storage::disk()->put($path, 'receipt contents');

        return FundTransfer::factory()->create([
            'batch_id' => $organiser === null ? $batch->id : null,
            'activity_id' => $activity?->getKey(),
            'direction' => $organiser === null
                ? FundTransferDirection::BatchToMain
                : FundTransferDirection::MainToOrganiser,
            'from_user_id' => $organiser === null ? $treasurer->id : $mainTreasurer->id,
            'from_user_name' => $organiser === null ? $treasurer->name : $mainTreasurer->name,
            'to_user_id' => $organiser === null ? $mainTreasurer->id : $organiser->id,
            'to_user_name' => $organiser === null ? $mainTreasurer->name : $organiser->name,
            'receipt_path' => $path,
        ]);
    }
}
