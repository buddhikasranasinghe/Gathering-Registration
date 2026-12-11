<?php

declare(strict_types=1);

namespace App\Participation\IO\Console\Commands;

use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Operations\Entities\Activity;
use App\Participation\Services\FundTransferService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class BackfillActivityFundingCommand extends Command
{
    protected $signature = 'treasury:backfill-activity-funding
                            {--dry-run : Show what would be created without writing}';

    protected $description = 'Record Main Treasury funding for activity payments that were made without a handover';

    public function handle(FundTransferService $transfers): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $mainTreasurer = $this->mainTreasurer();

        if ($mainTreasurer === null) {
            $this->error('No Main Treasurer account was found.');

            return self::FAILURE;
        }

        $available = $transfers->usableMainBalanceInHand();
        $created = 0;
        $funded = 0.0;
        $skipped = 0;

        Activity::query()
            ->whereHas('expenses')
            ->with('organisers:id,name')
            ->orderBy('id')
            ->each(function (Activity $activity) use ($transfers, $mainTreasurer, $dryRun, &$available, &$created, &$funded, &$skipped): void {
                $deficit = round(max(0.0, -$transfers->activityBalance($activity)), 2);

                if ($deficit <= 0.0) {
                    return;
                }

                if ($activity->organisers->isEmpty()) {
                    $this->warn("Skipped {$activity->name}: no organiser to hold the funds.");
                    $skipped++;

                    return;
                }

                if ($deficit > $available) {
                    $this->warn("Skipped {$activity->name}: needs {$deficit}, Main Treasury has {$available}.");
                    $skipped++;

                    return;
                }

                if ($dryRun) {
                    $this->line("Would fund {$deficit} for {$activity->name} from Main Treasury.");
                    $available -= $deficit;
                    $created++;
                    $funded += $deficit;

                    return;
                }

                $paidAt = $activity->expenses()->max('paid_at');

                try {
                    $transfers->fundActivityExpense(
                        $activity,
                        $mainTreasurer,
                        $deficit,
                        $paidAt === null ? now() : Carbon::parse($paidAt),
                        'Backfilled funding for activity payments.',
                    );
                } catch (ValidationException $exception) {
                    $this->warn("Skipped {$activity->name}: ".($exception->errors()['amount'][0] ?? $exception->getMessage()));
                    $skipped++;

                    return;
                }

                $available -= $deficit;
                $created++;
                $funded += $deficit;
            });

        $this->info(
            ($dryRun ? 'Would create ' : 'Created ').$created
            .' funding handover(s) for '.number_format($funded, 2)
            .', skipped '.$skipped.'.'
        );

        return self::SUCCESS;
    }

    private function mainTreasurer(): ?User
    {
        return User::query()
            ->where(function ($query): void {
                $query->where('role', UserRole::MainTreasurer->value)
                    ->orWhereHas('roles', fn ($roles) => $roles->where('name', UserRole::MainTreasurer->value));
            })
            ->orderBy('id')
            ->first();
    }
}
