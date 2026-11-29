<?php

declare(strict_types=1);

namespace Database\Seeders;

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
use App\Participation\Entities\PaymentMethod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

final class TreasuryVerificationSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        $superAdmin = $this->user('Verify Super Admin', 'verification.super@example.test', UserRole::SuperAdmin);
        $mainTreasurer = $this->user('Verify Main Treasurer', 'verification.main@example.test', UserRole::MainTreasurer);

        $batchA = $this->batch('Verify Batch A');
        $batchB = $this->batch('Verify Batch B');

        $treasurerA = $this->user('Verify Treasurer A', 'verification.batch-a@example.test', UserRole::Admin, $batchA);
        $treasurerB = $this->user('Verify Treasurer B', 'verification.batch-b@example.test', UserRole::Admin, $batchB);

        $organiserA = $this->user('Verify Organiser A', 'verification.organiser-a@example.test', UserRole::User);
        $organiserB = $this->user('Verify Organiser B', 'verification.organiser-b@example.test', UserRole::User);

        $this->paymentFor($batchA, 'Verify Payer A1', $superAdmin);
        $this->paymentFor($batchA, 'Verify Payer A2', $superAdmin);
        $this->paymentFor($batchB, 'Verify Payer B1', $superAdmin);
        $this->paymentFor($batchB, 'Verify Payer B2', $superAdmin);

        $completedActivity = Activity::query()->firstOrCreate(
            ['name' => 'Verify Activity — Completed'],
            [
                'scheduled_at' => Carbon::parse('2026-11-20')->toDateString(),
                'budget_amount' => '10000.00',
                'created_by' => $superAdmin->getKey(),
                'notes' => 'Seeded for treasury browser verification.',
            ],
        );
        $completedActivity->organisers()->syncWithoutDetaching([$organiserA->getKey(), $organiserB->getKey()]);
        $completedActivity->update([
            'completed_at' => Carbon::parse('2026-11-28 10:00:00'),
            'completed_by' => $superAdmin->getKey(),
        ]);

        $openActivity = Activity::query()->firstOrCreate(
            ['name' => 'Verify Activity — In Progress'],
            [
                'scheduled_at' => Carbon::parse('2026-12-05')->toDateString(),
                'budget_amount' => '8000.00',
                'created_by' => $superAdmin->getKey(),
                'notes' => 'Seeded for the manager completion toggle check.',
            ],
        );
        $openActivity->organisers()->syncWithoutDetaching([$organiserA->getKey()]);
        $openActivity->update([
            'completed_at' => null,
            'completed_by' => null,
        ]);

        $date = Carbon::parse('2026-11-20');

        $this->transfer([
            'batch_id' => $batchA->getKey(),
            'direction' => FundTransferDirection::BatchToMain,
            'from_user_id' => $treasurerA->getKey(),
            'to_user_id' => $mainTreasurer->getKey(),
            'amount' => '5000.00',
            'method' => FundTransferMethod::Cash,
            'reference' => 'VERIFY-BATCH-A-TO-MAIN',
            'handed_over_at' => $date->toDateString(),
            'status' => FundTransferStatus::Confirmed,
            'confirmed_by' => $mainTreasurer->getKey(),
            'confirmed_at' => $date,
        ]);

        $this->transfer([
            'batch_id' => $batchB->getKey(),
            'direction' => FundTransferDirection::BatchToMain,
            'from_user_id' => $treasurerB->getKey(),
            'to_user_id' => $mainTreasurer->getKey(),
            'amount' => '5000.00',
            'method' => FundTransferMethod::Cash,
            'reference' => 'VERIFY-BATCH-B-TO-MAIN',
            'handed_over_at' => $date->toDateString(),
            'status' => FundTransferStatus::Confirmed,
            'confirmed_by' => $mainTreasurer->getKey(),
            'confirmed_at' => $date,
        ]);

        $this->transfer([
            'batch_id' => $batchA->getKey(),
            'direction' => FundTransferDirection::MainToBatch,
            'from_user_id' => $mainTreasurer->getKey(),
            'to_user_id' => $treasurerA->getKey(),
            'amount' => '1000.00',
            'method' => FundTransferMethod::BankTransfer,
            'reference' => 'VERIFY-MAIN-TO-BATCH-A-PENDING',
            'handed_over_at' => $date->toDateString(),
            'status' => FundTransferStatus::Pending,
        ]);

        $this->transfer([
            'batch_id' => $batchB->getKey(),
            'direction' => FundTransferDirection::MainToBatch,
            'from_user_id' => $mainTreasurer->getKey(),
            'to_user_id' => $treasurerB->getKey(),
            'amount' => '1200.00',
            'method' => FundTransferMethod::Cash,
            'reference' => 'VERIFY-MAIN-TO-BATCH-B',
            'handed_over_at' => $date->toDateString(),
            'status' => FundTransferStatus::Confirmed,
            'confirmed_by' => $treasurerB->getKey(),
            'confirmed_at' => $date,
        ]);

        $this->transfer([
            'batch_id' => $batchA->getKey(),
            'activity_id' => $completedActivity->getKey(),
            'direction' => FundTransferDirection::BatchToOrganiser,
            'from_user_id' => $treasurerA->getKey(),
            'to_user_id' => $organiserA->getKey(),
            'amount' => '2000.00',
            'method' => FundTransferMethod::Cash,
            'reference' => 'VERIFY-BATCH-A-TO-ORGANISER-A',
            'handed_over_at' => $date->toDateString(),
            'status' => FundTransferStatus::Confirmed,
            'confirmed_by' => $organiserA->getKey(),
            'confirmed_at' => $date,
        ]);

        $this->transfer([
            'activity_id' => $completedActivity->getKey(),
            'direction' => FundTransferDirection::MainToOrganiser,
            'from_user_id' => $mainTreasurer->getKey(),
            'to_user_id' => $organiserB->getKey(),
            'amount' => '1500.00',
            'method' => FundTransferMethod::BankTransfer,
            'reference' => 'VERIFY-MAIN-TO-ORGANISER-B',
            'handed_over_at' => $date->toDateString(),
            'status' => FundTransferStatus::Confirmed,
            'confirmed_by' => $organiserB->getKey(),
            'confirmed_at' => $date,
        ]);

        $this->transfer([
            'activity_id' => $completedActivity->getKey(),
            'direction' => FundTransferDirection::OrganiserToMain,
            'from_user_id' => $organiserA->getKey(),
            'to_user_id' => $mainTreasurer->getKey(),
            'amount' => '500.00',
            'method' => FundTransferMethod::Cash,
            'reference' => 'VERIFY-ORGANISER-A-TO-MAIN-PENDING',
            'handed_over_at' => $date->toDateString(),
            'status' => FundTransferStatus::Pending,
        ]);

        $this->transfer([
            'batch_id' => $batchB->getKey(),
            'activity_id' => $completedActivity->getKey(),
            'direction' => FundTransferDirection::OrganiserToBatch,
            'from_user_id' => $organiserB->getKey(),
            'to_user_id' => $treasurerB->getKey(),
            'amount' => '300.00',
            'method' => FundTransferMethod::Cash,
            'reference' => 'VERIFY-ORGANISER-B-TO-BATCH-B',
            'handed_over_at' => $date->toDateString(),
            'status' => FundTransferStatus::Confirmed,
            'confirmed_by' => $treasurerB->getKey(),
            'confirmed_at' => $date,
        ]);

        $this->transfer([
            'batch_id' => $batchA->getKey(),
            'direction' => FundTransferDirection::BatchToMain,
            'from_user_id' => $treasurerA->getKey(),
            'to_user_id' => $mainTreasurer->getKey(),
            'amount' => '700.00',
            'method' => FundTransferMethod::Cash,
            'reference' => 'VERIFY-REJECTED-HANDOVER',
            'handed_over_at' => $date->toDateString(),
            'status' => FundTransferStatus::Rejected,
        ]);

        $this->transfer([
            'batch_id' => $batchA->getKey(),
            'direction' => FundTransferDirection::MainToBatch,
            'from_user_id' => $mainTreasurer->getKey(),
            'to_user_id' => $treasurerA->getKey(),
            'amount' => '400.00',
            'method' => FundTransferMethod::Cash,
            'reference' => 'VERIFY-CANCELLED-HANDOVER',
            'handed_over_at' => $date->toDateString(),
            'status' => FundTransferStatus::Cancelled,
        ]);
    }

    private function user(string $name, string $email, UserRole $role, ?Batch $batch = null): User
    {
        return User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'role' => $role,
                'batch_id' => $batch?->getKey(),
                'email_verified_at' => now(),
            ],
        );
    }

    private function batch(string $name): Batch
    {
        return Batch::query()->firstOrCreate(
            ['name' => $name],
            ['excel_mapper_name' => str()->slug($name)],
        );
    }

    private function paymentFor(Batch $batch, string $participantName, User $recordedBy): void
    {
        $participant = Participant::query()->firstOrCreate(
            ['name' => $participantName],
            [
                'batch_id' => $batch->getKey(),
                'attending' => true,
            ],
        );

        Payment::query()->firstOrCreate(
            [
                'participant_id' => $participant->getKey(),
                'amount' => '12000.00',
                'method' => PaymentMethod::BankTransfer->value,
                'paid_at' => Carbon::parse('2026-11-15')->toDateString(),
            ],
            ['recorded_by' => $recordedBy->getKey()],
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function transfer(array $attributes): void
    {
        FundTransfer::query()->firstOrCreate(
            ['reference' => $attributes['reference']],
            $attributes + [
                'from_user_name' => User::query()->findOrFail($attributes['from_user_id'])->name,
                'to_user_name' => User::query()->findOrFail($attributes['to_user_id'])->name,
            ],
        );
    }
}
