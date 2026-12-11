<?php

declare(strict_types=1);

namespace App\Participation\IO\Console\Commands;

use App\Participation\Entities\Participant;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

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
        $duplicates = 0;

        Participant::query()
            ->with('batch')
            ->whereNull('email')
            ->whereNull('archived_at')
            ->orderBy('id')
            ->chunkById(100, function ($participants) use ($dryRun, &$updated, &$skipped, &$duplicates): void {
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

                    $owner = $this->emailOwner($participant, $email);

                    if ($owner !== null) {
                        $duplicates++;
                        $this->warn(
                            'Skipped '.$this->describe($participant).': '.$email
                            .' is already used by '.$this->describe($owner).'.'
                        );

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
        $this->info(($dryRun ? 'Would update' : 'Updated')." {$updated} participant(s), skipped {$skipped}, duplicates {$duplicates}.");

        return self::SUCCESS;
    }

    /**
     * The email column is unique, so an address that another participant already owns cannot be copied.
     */
    private function emailOwner(Participant $participant, string $email): ?Participant
    {
        return Participant::query()
            ->with('batch')
            ->whereKeyNot($participant->getKey())
            ->whereRaw('LOWER(email) = ?', [Str::lower($email)])
            ->first();
    }

    private function describe(Participant $participant): string
    {
        return sprintf(
            '%s (#%d, batch: %s, NIC: %s, phone: %s)',
            $participant->name,
            $participant->getKey(),
            $participant->batch?->name ?? 'No batch',
            $participant->nic ?? '—',
            $participant->phone ?? '—',
        );
    }
}
