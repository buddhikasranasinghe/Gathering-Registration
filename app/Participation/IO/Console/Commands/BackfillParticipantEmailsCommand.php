<?php

declare(strict_types=1);

namespace App\Participation\IO\Console\Commands;

use App\Participation\Entities\Participant;
use Illuminate\Console\Command;

final class BackfillParticipantEmailsCommand extends Command
{
    protected $signature = 'participants:backfill-emails
                            {--dry-run : Show what would change without writing}';

    protected $description = 'Copy the last ticket recipient email into participants that have no email address';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $updated = 0;
        $skipped = 0;

        Participant::query()
            ->whereNull('email')
            ->whereNull('archived_at')
            ->orderBy('id')
            ->chunkById(100, function ($participants) use ($dryRun, &$updated, &$skipped): void {
                foreach ($participants as $participant) {
                    $email = $participant->issuedTickets()
                        ->whereNotNull('emailed_to')
                        ->orderByDesc('emailed_at')
                        ->orderByDesc('id')
                        ->value('emailed_to');

                    if (! is_string($email) || $email === '') {
                        $skipped++;

                        continue;
                    }

                    if ($dryRun) {
                        $this->line("Would set email for {$participant->name}: {$email}");
                        $updated++;

                        continue;
                    }

                    $participant->forceFill(['email' => $email])->save();
                    $updated++;
                    $this->line("Set email for {$participant->name}: {$email}");
                }
            });

        $this->newLine();
        $this->info(($dryRun ? 'Would update' : 'Updated')." {$updated} participant(s), skipped {$skipped}.");

        return self::SUCCESS;
    }
}
