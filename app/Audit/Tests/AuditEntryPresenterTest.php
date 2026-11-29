<?php

declare(strict_types=1);

namespace App\Audit\Tests;

use App\Audit\Entities\AuditLog;
use App\Audit\Presenters\AuditEntryPresenter;
use App\Foundation\Tests\TestCase;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityDocument;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Entities\ExpenseKind;
use App\Operations\Entities\Vendor;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferMethod;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use App\Participation\Entities\PaymentMethod;
use PHPUnit\Framework\Attributes\Test;

final class AuditEntryPresenterTest extends TestCase
{
    private AuditEntryPresenter $presenter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->presenter = $this->app->make(AuditEntryPresenter::class);
    }

    #[Test]
    public function a_recorded_activity_payment_shows_its_amount_type_date_and_activity(): void
    {
        $activity = Activity::factory()->create(['name' => 'Morning Snack']);
        $expense = ActivityExpense::factory()->create([
            'activity_id' => $activity->id,
            'amount' => 40000,
            'kind' => ExpenseKind::Advance,
            'method' => PaymentMethod::BankTransfer,
            'paid_at' => '2026-11-28',
        ]);
        $log = $this->logFor(ActivityExpense::class, $expense->id, 'created', attributes: [
            'amount' => '40000.00',
            'kind' => 'advance',
            'method' => 'bank_transfer',
            'paid_at' => '2026-11-28 00:00:00',
        ]);

        $entry = $this->presenter->present($log);

        $this->assertSame('Recorded an advance payment of Rs. 40,000.00 for Morning Snack', $entry['sentence']);
        $this->assertSame([
            'Date' => '28 Nov 2026',
            'Method' => 'Bank transfer',
        ], $entry['context']);
    }

    #[Test]
    public function an_amount_change_shows_the_before_and_after_amounts(): void
    {
        $activity = Activity::factory()->create(['name' => 'Morning Snack']);
        $expense = ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 10000]);
        $log = $this->logFor(ActivityExpense::class, $expense->id, 'updated', old: [
            'amount' => '10000.00',
            'updated_by' => 1,
            'updated_by_name' => 'Buddhika',
            'updated_at' => '2026-11-28T06:52:54.000000Z',
        ], attributes: [
            'amount' => '12500.00',
            'updated_by' => 2,
            'updated_by_name' => 'Nimal Perera',
            'updated_at' => '2026-11-28T13:13:33.000000Z',
        ]);

        $entry = $this->presenter->present($log);

        $this->assertSame('Changed advance payment for Morning Snack: Amount Rs. 10,000.00 → Rs. 12,500.00', $entry['sentence']);
        $this->assertArrayNotHasKey('Updated By Name', $entry['context']);
        $this->assertArrayNotHasKey('Updated At', $entry['context']);
        $this->assertContains('Updated By', array_column($entry['changes'], 'field'));
        $this->assertContains('Updated By Name', array_column($entry['changes'], 'field'));
        $this->assertContains('Updated At', array_column($entry['changes'], 'field'));
        $this->assertStringContainsString('2026-11-28T13:13:33.000000Z', json_encode($entry['changes']));
        $this->assertStringNotContainsString('2026-11-28T13:13:33.000000Z', $entry['sentence'].json_encode($entry['context']));
    }

    #[Test]
    public function a_deleted_participant_payment_keeps_the_participant_and_amount_readable(): void
    {
        $participant = Participant::factory()->create(['name' => 'Chamara Sandaruwan']);
        $payment = Payment::factory()->create(['participant_id' => $participant->id, 'amount' => 750]);
        $log = $this->logFor(Payment::class, $payment->id, 'deleted', old: [
            'amount' => '750.00',
            'method' => 'cash',
            'paid_at' => '2026-11-20 00:00:00',
        ]);

        $entry = $this->presenter->present($log);

        $this->assertSame('Deleted Rs. 750.00 payment for Chamara Sandaruwan', $entry['sentence']);
        $this->assertSame(['Date' => '20 Nov 2026', 'Method' => 'Cash'], $entry['context']);
    }

    #[Test]
    public function an_uploaded_document_names_the_file_and_activity(): void
    {
        $activity = Activity::factory()->create(['name' => 'Morning Snack']);
        $document = ActivityDocument::factory()->create(['activity_id' => $activity->id]);
        $log = $this->logFor(ActivityDocument::class, $document->id, 'created', attributes: [
            'original_name' => 'invoice.pdf',
        ]);

        $entry = $this->presenter->present($log);

        $this->assertSame('Uploaded invoice.pdf to Morning Snack', $entry['sentence']);
        $this->assertSame([], $entry['context']);
    }

    #[Test]
    public function a_removed_document_names_the_file_and_activity(): void
    {
        $activity = Activity::factory()->create(['name' => 'Morning Snack']);
        $document = ActivityDocument::factory()->create(['activity_id' => $activity->id]);
        $log = $this->logFor(ActivityDocument::class, $document->id, 'deleted', old: [
            'original_name' => 'invoice.pdf',
        ]);

        $entry = $this->presenter->present($log);

        $this->assertSame('Removed invoice.pdf from Morning Snack', $entry['sentence']);
    }

    #[Test]
    public function an_organiser_assignment_names_who_was_added_and_removed(): void
    {
        $activity = Activity::factory()->create(['name' => 'Morning Snack']);
        $log = $this->logFor(Activity::class, $activity->id, 'assigned', properties: [
            'organisers_from' => [2],
            'organisers_to' => [3],
            'organisers_from_names' => ['Kasun Silva'],
            'organisers_to_names' => ['Nimal Perera'],
        ]);

        $entry = $this->presenter->present($log);

        $this->assertSame('Changed organisers for Morning Snack: added Nimal Perera, removed Kasun Silva', $entry['sentence']);
    }

    #[Test]
    public function a_record_without_a_template_uses_a_generic_sentence(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Suhada Caters']);
        $log = $this->logFor(Vendor::class, $vendor->id, 'updated', old: [
            'phone' => '0111111111',
        ], attributes: [
            'phone' => '0222222222',
        ]);

        $entry = $this->presenter->present($log);

        $this->assertSame('Updated vendor Suhada Caters', $entry['sentence']);
        $this->assertSame(['Phone' => '0111111111 → 0222222222'], $entry['context']);
    }

    #[Test]
    public function a_recorded_handover_shows_its_amount_people_method_and_date(): void
    {
        $batch = Batch::factory()->create(['name' => 'Forty']);
        $transfer = FundTransfer::factory()->for($batch)->create([
            'amount' => 3000,
            'method' => FundTransferMethod::BankTransfer,
            'handed_over_at' => '2026-11-28',
        ]);
        $log = $this->logFor(FundTransfer::class, $transfer->id, 'created', attributes: [
            'amount' => '3000.00',
            'from_user_name' => 'Kamala Silva',
            'to_user_name' => 'Nimal Perera',
            'method' => 'bank_transfer',
            'handed_over_at' => '2026-11-28',
            'reference' => 'REF-1',
        ], properties: ['subject_name' => 'Forty']);

        $entry = $this->presenter->present($log);

        $this->assertSame('Recorded handover of Rs. 3,000.00 from Kamala Silva to Nimal Perera', $entry['sentence']);
        $this->assertSame([
            'From' => 'Kamala Silva',
            'To' => 'Nimal Perera',
            'Method' => 'Bank transfer',
            'Handed over on' => '28 Nov 2026',
        ], $entry['context']);
    }

    #[Test]
    public function a_confirmed_handover_says_who_confirmed_it(): void
    {
        $batch = Batch::factory()->create(['name' => 'Forty']);
        $transfer = FundTransfer::factory()->for($batch)->create(['amount' => 3000]);
        $log = $this->logFor(FundTransfer::class, $transfer->id, 'updated', old: [
            'status' => 'pending',
            'method' => 'cash',
        ], attributes: [
            'amount' => '3000.00',
            'from_user_name' => 'Kamala Silva',
            'to_user_name' => 'Nimal Perera',
            'method' => 'cash',
            'status' => 'confirmed',
        ], properties: ['subject_name' => 'Forty']);

        $entry = $this->presenter->present($log);

        $this->assertSame('Confirmed handover of Rs. 3,000.00 from Kamala Silva to Nimal Perera', $entry['sentence']);
        $this->assertSame('Cash', $entry['context']['Method']);
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $properties
     */
    private function logFor(
        string $subjectType,
        int $subjectId,
        string $event,
        array $old = [],
        array $attributes = [],
        array $properties = [],
    ): AuditLog {
        return AuditLog::query()->create([
            'log_name' => 'audit',
            'description' => 'Entry',
            'event' => $event,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'attribute_changes' => ['old' => $old, 'attributes' => $attributes],
            'properties' => $properties,
        ]);
    }
}
