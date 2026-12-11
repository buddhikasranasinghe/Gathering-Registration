<?php

declare(strict_types=1);

namespace App\Audit\Tests;

use App\Audit\Entities\AuditLog;
use App\Foundation\Tests\Concerns\StoresDirectUploads;
use App\Foundation\Tests\TestCase;
use App\Foundation\Uploads\UploadPurpose;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityDocument;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Entities\ExpenseKind;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use App\Participation\Entities\PaymentMethod;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class AuditLogTest extends TestCase
{
    use StoresDirectUploads;

    #[Test]
    public function recording_a_participant_payment_writes_an_audit_entry(): void
    {
        $participant = Participant::factory()->create();
        $admin = User::factory()->superAdmin()->create(['name' => 'Buddhika']);

        $this->actingAs($admin)->post(route('participants.payments.store', $participant), [
            'amount' => '1500.50',
            'method' => PaymentMethod::Cash->value,
            'paid_at' => '2026-11-20',
        ])->assertRedirect();

        $payment = Payment::query()->sole();
        $log = $this->logFor(Payment::class, $payment->id);

        $this->assertSame('created', $log->event);
        $this->assertSame($admin->id, $log->causer_id);
        $this->assertSame('Buddhika', $log->actorName());
        $this->assertSame('Payment', $log->subjectLabel());
        $this->assertSame('1500.50', $log->attribute_changes['attributes']['amount']);
    }

    #[Test]
    public function updating_a_participant_payment_records_the_old_and_new_values(): void
    {
        $participant = Participant::factory()->create();
        $admin = User::factory()->superAdmin()->create(['name' => 'Buddhika']);
        $payment = Payment::factory()->create([
            'participant_id' => $participant->id,
            'amount' => 1000,
        ]);

        $this->actingAs($admin)->patch(route('participants.payments.update', [$participant, $payment]), [
            'amount' => '2000.00',
            'method' => PaymentMethod::BankTransfer->value,
            'paid_at' => '2026-11-21',
        ])->assertRedirect();

        $log = $this->logFor(Payment::class, $payment->id, 'updated');

        $this->assertSame('1000.00', $log->attribute_changes['old']['amount']);
        $this->assertSame('2000.00', $log->attribute_changes['attributes']['amount']);
        $this->assertSame($admin->id, $log->causer_id);
    }

    #[Test]
    public function deleting_a_participant_payment_keeps_a_snapshot_of_the_payment(): void
    {
        $participant = Participant::factory()->create();
        $admin = User::factory()->superAdmin()->create();
        $payment = Payment::factory()->create([
            'participant_id' => $participant->id,
            'amount' => 750,
        ]);

        $this->actingAs($admin)->delete(route('participants.payments.destroy', [$participant, $payment]))
            ->assertRedirect();

        $log = $this->logFor(Payment::class, $payment->id, 'deleted');

        $this->assertSame('750.00', $log->attribute_changes['old']['amount']);
        $this->assertSame($admin->id, $log->causer_id);
    }

    #[Test]
    public function an_organiser_changing_an_activity_payment_is_audited(): void
    {
        $organiser = User::factory()->create(['name' => 'Nimal Perera']);
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);
        FundTransfer::factory()->create([
            'batch_id' => null,
            'activity_id' => $activity->id,
            'direction' => FundTransferDirection::MainToOrganiser,
            'to_user_id' => $organiser->id,
            'to_user_name' => $organiser->name,
            'amount' => 40000,
            'status' => FundTransferStatus::Confirmed,
        ]);

        $this->actingAs($organiser)->post(route('operations.activities.expenses.store', $activity), [
            'amount' => 40000,
            'kind' => ExpenseKind::Advance->value,
            'paid_at' => '2026-11-28',
            'method' => PaymentMethod::BankTransfer->value,
        ])->assertRedirect();

        $expense = ActivityExpense::query()->sole();
        $log = $this->logFor(ActivityExpense::class, $expense->id);

        $this->assertSame('created', $log->event);
        $this->assertSame($organiser->id, $log->causer_id);
        $this->assertSame('Nimal Perera', $log->actorName());
        $this->assertSame('Activity payment', $log->subjectLabel());
    }

    #[Test]
    public function an_organiser_uploading_and_deleting_a_document_is_audited(): void
    {
        Storage::fake();
        $organiser = User::factory()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);

        $this->actingAs($organiser)->post(route('operations.activities.documents.store', $activity), [
            'file_key' => $this->storeUploadedFile(UploadPurpose::ActivityDocument, 'invoice.pdf', (string) $activity->id),
            'file_name' => 'invoice.pdf',
        ])->assertRedirect();

        $document = ActivityDocument::query()->sole();
        $uploadLog = $this->logFor(ActivityDocument::class, $document->id, 'created');
        $this->assertSame($organiser->id, $uploadLog->causer_id);
        $this->assertSame('invoice.pdf', $uploadLog->attribute_changes['attributes']['original_name']);

        $this->actingAs($organiser)
            ->delete(route('operations.activities.documents.destroy', [$activity, $document]))
            ->assertRedirect();

        $deleteLog = $this->logFor(ActivityDocument::class, $document->id, 'deleted');
        $this->assertSame('invoice.pdf', $deleteLog->attribute_changes['old']['original_name']);
    }

    #[Test]
    public function assigning_organisers_writes_an_audit_entry(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $organiser = User::factory()->create();
        $activity = Activity::factory()->create();

        $this->actingAs($admin)->patch(route('operations.activities.organisers.update', $activity), [
            'organiser_ids' => [$organiser->id],
        ])->assertRedirect();

        $log = AuditLog::query()
            ->where('subject_type', Activity::class)
            ->where('subject_id', $activity->id)
            ->where('event', 'assigned')
            ->sole();

        $this->assertSame($admin->id, $log->causer_id);
        $this->assertSame([$organiser->id], $log->properties['organisers_to']);
    }

    #[Test]
    public function only_a_super_admin_can_open_the_audit_log(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('audit.index'))
            ->assertOk()
            ->assertSee('Audit log')
            ->assertSee('This log is read-only');

        $this->actingAs(User::factory()->mainTreasurer()->create())
            ->get(route('audit.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->get(route('audit.index'))
            ->assertForbidden();
    }

    #[Test]
    public function the_audit_log_can_be_filtered_by_action(): void
    {
        AuditLog::query()->create(['log_name' => 'audit', 'description' => 'Created entry', 'event' => 'created']);
        AuditLog::query()->create(['log_name' => 'audit', 'description' => 'Deleted entry', 'event' => 'deleted']);

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('audit.index', ['event' => 'deleted']))
            ->assertOk()
            ->assertViewHas('logs', fn ($logs): bool => $logs->total() === 1);
    }

    #[Test]
    public function the_audit_log_can_be_searched_by_a_changed_value(): void
    {
        AuditLog::query()->create([
            'log_name' => 'audit',
            'description' => 'Updated entry',
            'event' => 'updated',
            'attribute_changes' => [
                'old' => ['note' => 'before'],
                'attributes' => ['note' => 'unique-search-marker'],
            ],
        ]);
        AuditLog::query()->create(['log_name' => 'audit', 'description' => 'Other entry', 'event' => 'created']);

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('audit.index', ['search' => 'unique-search-marker']))
            ->assertOk()
            ->assertViewHas('logs', fn ($logs): bool => $logs->total() === 1);
    }

    #[Test]
    public function the_audit_log_displays_readable_descriptions_with_expandable_changes(): void
    {
        $activity = Activity::factory()->create(['name' => 'Morning Snack']);
        $expense = ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 10000]);
        AuditLog::query()->create([
            'log_name' => 'audit',
            'description' => 'Entry',
            'event' => 'updated',
            'subject_type' => ActivityExpense::class,
            'subject_id' => $expense->id,
            'attribute_changes' => [
                'old' => [
                    'amount' => '10000.00',
                    'updated_by_name' => 'Buddhika',
                    'updated_at' => '2026-11-28T06:52:54.000000Z',
                ],
                'attributes' => [
                    'amount' => '12500.00',
                    'updated_by_name' => 'Nimal Perera',
                    'updated_at' => '2026-11-28T13:13:33.000000Z',
                ],
            ],
        ]);

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('audit.index'))
            ->assertOk()
            ->assertSee('Changed advance payment for Morning Snack: Amount', false)
            ->assertSee('Rs. 10,000.00')
            ->assertSee('Rs. 12,500.00')
            ->assertSee('View all changes')
            ->assertSee('Updated By Name');
    }

    #[Test]
    public function an_audit_entry_cannot_be_changed(): void
    {
        $log = AuditLog::query()->create([
            'log_name' => 'audit',
            'description' => 'Original entry',
            'event' => 'created',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Audit log entries cannot be changed.');

        $log->update(['description' => 'Changed entry']);
    }

    #[Test]
    public function an_audit_entry_cannot_be_deleted(): void
    {
        $log = AuditLog::query()->create([
            'log_name' => 'audit',
            'description' => 'Original entry',
            'event' => 'created',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Audit log entries cannot be deleted.');

        $log->delete();
    }

    private function logFor(string $subjectType, int $subjectId, string $event = 'created'): AuditLog
    {
        return AuditLog::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('event', $event)
            ->sole();
    }
}
