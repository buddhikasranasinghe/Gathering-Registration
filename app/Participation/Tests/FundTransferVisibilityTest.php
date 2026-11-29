<?php

declare(strict_types=1);

namespace App\Participation\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use PHPUnit\Framework\Attributes\Test;

final class FundTransferVisibilityTest extends TestCase
{
    #[Test]
    public function test_main_treasurer_sees_every_handover_in_the_global_history(): void
    {
        [$transfers, $mainTreasurer] = $this->seedGlobalHistory();

        $this->assertGlobalHistory($mainTreasurer, $transfers);
    }

    #[Test]
    public function test_super_admin_sees_every_handover_in_the_global_history(): void
    {
        [$transfers] = $this->seedGlobalHistory();

        $this->assertGlobalHistory(User::factory()->superAdmin()->create(), $transfers);
    }

    #[Test]
    public function test_batch_treasurer_only_sees_handovers_for_their_batch(): void
    {
        $batchA = Batch::factory()->create(['name' => 'History Batch A']);
        $batchB = Batch::factory()->create(['name' => 'History Batch B']);
        $treasurerA = User::factory()->admin()->create(['batch_id' => $batchA->id]);
        $treasurerB = User::factory()->admin()->create(['batch_id' => $batchB->id]);
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $transferA = FundTransfer::factory()->for($batchA)->for($treasurerA, 'fromUser')->create([
            'to_user_id' => $mainTreasurer->id,
            'to_user_name' => $mainTreasurer->name,
            'reference' => 'BATCH-A-HISTORY',
        ]);
        $transferB = FundTransfer::factory()->for($batchB)->for($treasurerB, 'fromUser')->create([
            'to_user_id' => $mainTreasurer->id,
            'to_user_name' => $mainTreasurer->name,
            'reference' => 'BATCH-B-HISTORY',
        ]);

        $response = $this->actingAs($treasurerA)->get(route('treasury.batches.show', [
            'batch' => $batchA,
            'section' => 'handovers',
            'direction' => 'send',
        ]));

        $response->assertOk();
        $response->assertSeeText('BATCH-A-HISTORY');
        $response->assertDontSeeText('BATCH-B-HISTORY');
        $response->assertViewHas('handovers', fn (array $handovers): bool => $handovers['history']->count() === 1
            && $handovers['history']->contains($transferA)
            && ! $handovers['history']->contains($transferB));
    }

    #[Test]
    public function test_organiser_only_sees_activity_handovers_involving_them(): void
    {
        $organiserA = User::factory()->create(['name' => 'Organiser A']);
        $organiserB = User::factory()->create(['name' => 'Organiser B']);
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $activity = Activity::factory()->create(['name' => 'Shared activity']);
        $activity->organisers()->attach([$organiserA->id, $organiserB->id]);

        $transferA = FundTransfer::factory()->fromMain()->create([
            'activity_id' => $activity->id,
            'from_user_id' => $mainTreasurer->id,
            'from_user_name' => $mainTreasurer->name,
            'to_user_id' => $organiserA->id,
            'to_user_name' => $organiserA->name,
            'reference' => 'ORGANISER-A-HISTORY',
        ]);
        $transferB = FundTransfer::factory()->fromMain()->create([
            'activity_id' => $activity->id,
            'from_user_id' => $mainTreasurer->id,
            'from_user_name' => $mainTreasurer->name,
            'to_user_id' => $organiserB->id,
            'to_user_name' => $organiserB->name,
            'reference' => 'ORGANISER-B-HISTORY',
        ]);

        $response = $this->actingAs($organiserA)->get(route('operations.activities.show', $activity));

        $response->assertOk();
        $response->assertSeeText('ORGANISER-A-HISTORY');
        $response->assertDontSeeText('ORGANISER-B-HISTORY');
        $response->assertViewHas('activityFunds', fn (array $funds): bool => $funds['history']->count() === 1
            && $funds['history']->contains($transferA)
            && ! $funds['history']->contains($transferB));
    }

    #[Test]
    public function test_manager_sees_every_handover_for_an_activity(): void
    {
        $organiserA = User::factory()->create();
        $organiserB = User::factory()->create();
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach([$organiserA->id, $organiserB->id]);

        $transferA = FundTransfer::factory()->fromMain()->create([
            'activity_id' => $activity->id,
            'from_user_id' => $mainTreasurer->id,
            'from_user_name' => $mainTreasurer->name,
            'to_user_id' => $organiserA->id,
            'to_user_name' => $organiserA->name,
        ]);
        $transferB = FundTransfer::factory()->fromMain()->create([
            'activity_id' => $activity->id,
            'from_user_id' => $mainTreasurer->id,
            'from_user_name' => $mainTreasurer->name,
            'to_user_id' => $organiserB->id,
            'to_user_name' => $organiserB->name,
        ]);

        $response = $this->actingAs($mainTreasurer)->get(route('operations.activities.show', $activity));

        $response->assertOk();
        $response->assertViewHas('activityFunds', fn (array $funds): bool => $funds['history']->count() === 2
            && $funds['history']->contains($transferA)
            && $funds['history']->contains($transferB));
    }

    /**
     * @param  array<int, FundTransfer>  $transfers
     */
    private function assertGlobalHistory(User $user, array $transfers): void
    {
        $response = $this->actingAs($user)->get(route('treasury.index', [
            'section' => 'handovers',
            'direction' => 'send',
        ]));

        $response->assertOk();

        foreach ($transfers as $transfer) {
            $response->assertSeeText($transfer->reference);
        }

        $response->assertViewHas('handovers', fn (array $handovers): bool => $handovers['history']->count() === count($transfers)
            && collect($transfers)->every(fn (FundTransfer $transfer): bool => $handovers['history']->contains($transfer)));
    }

    /**
     * @return array{0: array<int, FundTransfer>, 1: User}
     */
    private function seedGlobalHistory(): array
    {
        $batchA = Batch::factory()->create(['name' => 'Global Batch A']);
        $batchB = Batch::factory()->create(['name' => 'Global Batch B']);
        $treasurerA = User::factory()->admin()->create(['batch_id' => $batchA->id]);
        $treasurerB = User::factory()->admin()->create(['batch_id' => $batchB->id]);
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $organiser = User::factory()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);

        $transfers = [
            FundTransfer::factory()->for($batchA)->for($treasurerA, 'fromUser')->create([
                'to_user_id' => $mainTreasurer->id,
                'to_user_name' => $mainTreasurer->name,
                'reference' => 'GLOBAL-BATCH-A',
            ]),
            FundTransfer::factory()->for($batchB)->for($treasurerB, 'fromUser')->create([
                'to_user_id' => $mainTreasurer->id,
                'to_user_name' => $mainTreasurer->name,
                'reference' => 'GLOBAL-BATCH-B',
            ]),
            FundTransfer::factory()->fromMain()->create([
                'activity_id' => $activity->id,
                'direction' => FundTransferDirection::MainToOrganiser,
                'from_user_id' => $mainTreasurer->id,
                'from_user_name' => $mainTreasurer->name,
                'to_user_id' => $organiser->id,
                'to_user_name' => $organiser->name,
                'reference' => 'GLOBAL-ACTIVITY',
            ]),
        ];

        return [$transfers, $mainTreasurer];
    }
}
