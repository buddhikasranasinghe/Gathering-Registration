<?php

declare(strict_types=1);

namespace App\Identity\IO\Console\Commands;

use App\Identity\Entities\User;
use App\Participation\Entities\Participant;
use Illuminate\Console\Command;

final class BackfillUserNicknamesCommand extends Command
{
    protected $signature = 'users:backfill-nicknames
                            {--dry-run : Show what would change without writing}';

    protected $description = 'Copy participant call names into user nicknames where missing';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $updated = 0;
        $skipped = 0;

        User::query()
            ->whereNotNull('email')
            ->where(function ($query): void {
                $query->whereNull('nickname')
                    ->orWhere('nickname', '');
            })
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($dryRun, &$updated, &$skipped): void {
                foreach ($users as $user) {
                    $callName = Participant::query()
                        ->where('email', $user->email)
                        ->whereNotNull('call_name')
                        ->value('call_name');

                    $callName = is_string($callName) ? trim($callName) : null;

                    if ($callName === null || $callName === '') {
                        $skipped++;

                        continue;
                    }

                    if ($dryRun) {
                        $this->line("Would set nickname for {$user->email}: {$callName}");
                        $updated++;

                        continue;
                    }

                    $user->forceFill(['nickname' => $callName])->save();
                    $updated++;
                    $this->line("Set nickname for {$user->email}: {$callName}");
                }
            });

        $this->newLine();
        $this->info(($dryRun ? 'Would update' : 'Updated')." {$updated} user(s), skipped {$skipped}.");

        return self::SUCCESS;
    }
}
