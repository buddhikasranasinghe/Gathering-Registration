<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityExpense;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferStatus;
use PHPUnit\Framework\Attributes\Test;

final class BackfillActivityFundingCommandTest extends TestCase
{
    #[Test]
    public function when_an_activity_has_unfunded_payments_then_main_treasury_funds_them(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 10000);
        $activity = Activity::factory()->create();
        $organiser = User::factory()->create();
        $activity->organisers()->attach($organiser);
        ActivityExpense::factory()->create([
            'activity_id' => $activity->id,
            'amount' => 4000,
            'paid_at' => '2026-11-20 10:00:00',
        ]);

        $this->artisan('treasury:backfill-activity-funding')
            ->expectsOutputToContain('Created 1 funding handover(s) for 4,000.00, skipped 0.')
            ->assertSuccessful();

        $funding = FundTransfer::query()->where('direction', FundTransferDirection::MainToOrganiser)->sole();
        $this->assertSame(FundTransferDirection::MainToOrganiser, $funding->direction);
        $this->assertSame(FundTransferStatus::Confirmed, $funding->status);
        $this->assertSame('4000.00', $funding->amount);
        $this->assertSame($organiser->getKey(), $funding->to_user_id);
        $this->assertSame('2026-11-20', $funding->handed_over_at->toDateString());
    }

    #[Test]
    public function when_the_command_runs_again_then_nothing_extra_is_created(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 10000);
        $activity = Activity::factory()->create();
        $activity->organisers()->attach(User::factory()->create());
        ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 4000]);

        $this->artisan('treasury:backfill-activity-funding')->assertSuccessful();
        $this->artisan('treasury:backfill-activity-funding')
            ->expectsOutputToContain('Created 0 funding handover(s) for 0.00, skipped 0.')
            ->assertSuccessful();

        $this->assertSame(1, FundTransfer::query()->where('direction', FundTransferDirection::MainToOrganiser)->count());
    }

    #[Test]
    public function when_run_in_dry_mode_then_nothing_is_written(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $this->seedMainFunds($mainTreasurer, 10000);
        $activity = Activity::factory()->create();
        $activity->organisers()->attach(User::factory()->create());
        ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 4000]);

        $this->artisan('treasury:backfill-activity-funding', ['--dry-run' => true])
            ->expectsOutputToContain('Would create 1 funding handover(s) for 4,000.00, skipped 0.')
            ->assertSuccessful();

        $this->assertSame(0, FundTransfer::query()->where('direction', FundTransferDirection::MainToOrganiser)->count());
    }

    #[Test]
    public function when_main_treasury_cannot_cover_the_deficit_then_the_activity_is_skipped(): void
    {
        User::factory()->mainTreasurer()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach(User::factory()->create());
        ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 4000]);

        $this->artisan('treasury:backfill-activity-funding')
            ->expectsOutputToContain('Skipped')
            ->expectsOutputToContain('Created 0 funding handover(s) for 0.00, skipped 1.')
            ->assertSuccessful();

        $this->assertSame(0, FundTransfer::query()->where('direction', FundTransferDirection::MainToOrganiser)->count());
    }

    #[Test]
    public function when_no_main_treasurer_exists_then_the_command_fails(): void
    {
        $this->artisan('treasury:backfill-activity-funding')->assertFailed();
    }

    private function seedMainFunds(User $mainTreasurer, float $amount): void
    {
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);

        FundTransfer::factory()->create([
            'batch_id' => $batch->id,
            'direction' => FundTransferDirection::BatchToMain,
            'from_user_id' => $batchTreasurer->getKey(),
            'from_user_name' => $batchTreasurer->name,
            'to_user_id' => $mainTreasurer->getKey(),
            'to_user_name' => $mainTreasurer->name,
            'amount' => $amount,
            'status' => FundTransferStatus::Confirmed,
        ]);
    }
}
