<?php

declare(strict_types=1);

namespace App\Operations\Tests;

use App\Foundation\Tests\Concerns\StoresDirectUploads;
use App\Foundation\Tests\TestCase;
use App\Foundation\Uploads\UploadPurpose;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Entities\ExpenseKind;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\PaymentMethod;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;

final class ActivityExpenseTest extends TestCase
{
    use StoresDirectUploads;

    #[Test]
    public function when_an_organiser_records_an_advance_then_the_payment_and_documents_are_saved(): void
    {
        Storage::fake();
        $organiser = User::factory()->create(['name' => 'Nimal Perera']);
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);
        $this->fundActivity($activity, $organiser, 40000);

        $response = $this->actingAs($organiser)
            ->post(route('operations.activities.expenses.store', $activity), [
                'amount' => 40000,
                'kind' => ExpenseKind::Advance->value,
                'paid_at' => '2026-11-28',
                'method' => PaymentMethod::BankTransfer->value,
                'note' => 'First advance',
                'document_keys' => [$this->storeUploadedFile(UploadPurpose::ActivityDocument, 'slip.pdf', (string) $activity->id)],
                'document_names' => ['slip.pdf'],
            ]);

        $response->assertRedirect(route('operations.activities.show', $activity));

        $expense = ActivityExpense::query()->firstOrFail();
        $this->assertSame('40000.00', $expense->amount);
        $this->assertSame(ExpenseKind::Advance, $expense->kind);
        $this->assertSame(PaymentMethod::BankTransfer, $expense->method);
        $this->assertSame('Nimal Perera', $expense->recorded_by_name);
        $this->assertCount(1, $expense->documents);
        Storage::assertExists($expense->documents->first()->path);
    }

    #[Test]
    public function when_an_organiser_attaches_several_documents_then_all_are_saved(): void
    {
        Storage::fake();
        $organiser = User::factory()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);
        $this->fundActivity($activity, $organiser, 15000);

        $response = $this->actingAs($organiser)
            ->post(route('operations.activities.expenses.store', $activity), [
                'amount' => 15000,
                'kind' => ExpenseKind::Final->value,
                'paid_at' => '2026-11-28',
                'method' => PaymentMethod::Cash->value,
                'document_keys' => [
                    $this->storeUploadedFile(UploadPurpose::ActivityDocument, 'receipt.pdf', (string) $activity->id),
                    $this->storeUploadedFile(UploadPurpose::ActivityDocument, 'receipt.png', (string) $activity->id),
                ],
                'document_names' => ['receipt.pdf', 'receipt.png'],
            ]);

        $response->assertRedirect(route('operations.activities.show', $activity));

        $expense = ActivityExpense::query()->firstOrFail();

        $this->assertCount(2, $expense->documents);
        $this->assertEqualsCanonicalizing(
            ['receipt.pdf', 'receipt.png'],
            $expense->documents->pluck('original_name')->all(),
        );

        foreach ($expense->documents as $document) {
            Storage::assertExists($document->path);
        }
    }

    #[Test]
    public function when_no_amount_is_given_then_the_payment_is_rejected(): void
    {
        $activity = Activity::factory()->create();

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->post(route('operations.activities.expenses.store', $activity), [
                'kind' => ExpenseKind::Advance->value,
                'paid_at' => '2026-11-28',
                'method' => PaymentMethod::Cash->value,
            ]);

        $response->assertSessionHasErrors('amount');
        $this->assertSame(0, ActivityExpense::query()->count());
    }

    #[Test]
    public function when_a_payment_is_updated_then_the_new_amount_is_saved(): void
    {
        $activity = Activity::factory()->create();
        $expense = ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 10000]);
        $editor = User::factory()->mainTreasurer()->create(['name' => 'Treasurer Editor']);
        $this->fundActivity($activity, $editor, 25000);

        $response = $this->actingAs($editor)
            ->patch(route('operations.activities.expenses.update', [$activity, $expense]), [
                'amount' => 25000,
                'kind' => ExpenseKind::Final->value,
                'paid_at' => '2026-11-29',
                'method' => PaymentMethod::Cash->value,
                'note' => 'Settled in full',
            ]);

        $response->assertRedirect(route('operations.activities.show', $activity));
        $expense->refresh();
        $this->assertSame('25000.00', $expense->amount);
        $this->assertSame(ExpenseKind::Final, $expense->kind);
        $this->assertSame($editor->getKey(), $expense->updated_by);
        $this->assertSame('Treasurer Editor', $expense->updated_by_name);
    }

    #[Test]
    public function when_a_payment_is_deleted_then_it_and_its_documents_are_removed(): void
    {
        Storage::fake();
        $activity = Activity::factory()->create();
        $expense = ActivityExpense::factory()->create(['activity_id' => $activity->id]);
        $document = $expense->documents()->create([
            'activity_id' => $activity->id,
            'path' => 'activity-documents/receipt.pdf',
            'disk' => 'local',
            'original_name' => 'receipt.pdf',
        ]);
        Storage::put($document->path, 'contents');

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->delete(route('operations.activities.expenses.destroy', [$activity, $expense]));

        $response->assertRedirect(route('operations.activities.show', $activity));
        $this->assertDatabaseMissing('activity_expenses', ['id' => $expense->id]);
        $this->assertDatabaseMissing('activity_documents', ['id' => $document->id]);
        Storage::assertMissing($document->path);
    }

    #[Test]
    public function when_an_expense_belongs_to_another_activity_then_the_request_returns_404(): void
    {
        $activity = Activity::factory()->create();
        $otherActivity = Activity::factory()->create();
        $expense = ActivityExpense::factory()->create(['activity_id' => $otherActivity->id]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->delete(route('operations.activities.expenses.destroy', [$activity, $expense]));

        $response->assertNotFound();
        $this->assertDatabaseHas('activity_expenses', ['id' => $expense->id]);
    }

    #[Test]
    public function when_an_unassigned_user_records_a_payment_then_the_request_is_forbidden(): void
    {
        $activity = Activity::factory()->create();

        $response = $this->actingAs(User::factory()->create())
            ->post(route('operations.activities.expenses.store', $activity), [
                'amount' => 1000,
                'kind' => ExpenseKind::Advance->value,
                'paid_at' => '2026-11-28',
                'method' => PaymentMethod::Cash->value,
            ]);

        $response->assertForbidden();
        $this->assertSame(0, ActivityExpense::query()->count());
    }

    #[Test]
    public function when_a_manager_opens_an_activity_then_the_payment_detail_dialog_supports_editing(): void
    {
        Storage::fake();
        $activity = Activity::factory()->create(['name' => 'Lunch']);
        $expense = ActivityExpense::factory()->create([
            'activity_id' => $activity->id,
            'amount' => 15000,
            'paid_at' => '2026-11-28 12:30:00',
            'note' => 'Catering deposit',
        ]);
        $expense->documents()->create([
            'activity_id' => $activity->id,
            'path' => 'activity-documents/receipt.pdf',
            'disk' => 'local',
            'original_name' => 'receipt.pdf',
        ]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('operations.activities.show', $activity));

        $response->assertOk();
        $response->assertSee('Payment history');
        $response->assertSee('id="payment-detail"', false);
        $response->assertSee('data-payment-open', false);
        $response->assertSee('data-payment-form-tab="details"', false);
        $response->assertSee('data-payment-form-tab="slip"', false);
        $response->assertSee('id="payment-edit-form"', false);
        $response->assertSee('id="payment-delete-form"', false);
        $response->assertSee('data-payment-amount="15,000.00"', false);
        $response->assertSee('data-payment-note="Catering deposit"', false);
        $response->assertSee('data-payment-document-list', false);
        $response->assertSee('name="expense_id"', false);
        $response->assertDontSee('name="reference"', false);
        $response->assertDontSee('name="document_type"', false);
    }

    #[Test]
    public function when_an_organiser_opens_an_activity_then_the_payment_detail_dialog_allows_editing(): void
    {
        $organiser = User::factory()->create();
        $activity = Activity::factory()->create(['name' => 'Lunch']);
        $activity->organisers()->attach($organiser);
        ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 15000]);

        $response = $this->actingAs($organiser)
            ->get(route('operations.activities.show', $activity));

        $response->assertOk();
        $response->assertSee('id="payment-detail"', false);
        $response->assertSee('Edit payment');
        $response->assertSee('id="payment-edit-form"', false);
        $response->assertSee('Save changes');
        $response->assertDontSee('data-payment-read-type', false);
    }

    #[Test]
    public function when_an_organiser_updates_a_payment_then_the_change_is_saved_and_audited(): void
    {
        $organiser = User::factory()->create(['name' => 'Nimal Perera']);
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);
        $expense = ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 10000]);
        $this->fundActivity($activity, $organiser, 12500);

        $response = $this->actingAs($organiser)
            ->patch(route('operations.activities.expenses.update', [$activity, $expense]), [
                'amount' => 12500,
                'kind' => ExpenseKind::Final->value,
                'paid_at' => '2026-11-29',
                'method' => PaymentMethod::Cash->value,
                'note' => 'Corrected by organiser',
            ]);

        $response->assertRedirect(route('operations.activities.show', $activity));
        $this->assertSame('12500.00', $expense->fresh()->amount);
        $this->assertDatabaseHas('activity_log', [
            'subject_type' => ActivityExpense::class,
            'subject_id' => $expense->id,
            'event' => 'updated',
            'causer_id' => $organiser->id,
        ]);
    }

    #[Test]
    public function when_a_payment_update_fails_validation_then_the_detail_dialog_reopens_with_submitted_values(): void
    {
        $activity = Activity::factory()->create();
        $expense = ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 10000]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->from(route('operations.activities.show', $activity))
            ->followingRedirects()
            ->patch(route('operations.activities.expenses.update', [$activity, $expense]), [
                'payment_id' => $expense->id,
                'amount' => 0,
                'kind' => ExpenseKind::Final->value,
                'paid_at' => '2026-11-29',
                'method' => PaymentMethod::Cash->value,
                'note' => 'Draft note',
            ]);

        $response->assertOk();
        $response->assertSee('data-payment-open-error="1"', false);
        $response->assertSee('data-payment-old-amount="0"', false);
        $response->assertSee('data-payment-old-note="Draft note"', false);
        $this->assertSame('10000.00', $expense->fresh()->amount);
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
