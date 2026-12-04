<?php

declare(strict_types=1);

namespace App\Foundation\IO\Console\Commands;

use App\Foundation\Uploads\UploadPurpose;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

final class PruneIncomingUploadsCommand extends Command
{
    protected $signature = 'uploads:prune-incoming
                            {--hours=24 : Delete uploads older than this many hours}';

    protected $description = 'Delete files that were uploaded but never attached to a record';

    public function handle(): int
    {
        $disk = Storage::disk();
        $cutoff = now()->subHours((int) $this->option('hours'))->getTimestamp();
        $deleted = 0;

        foreach (UploadPurpose::cases() as $purpose) {
            foreach ($disk->allFiles($purpose->incomingDirectory()) as $path) {
                if ($disk->lastModified($path) > $cutoff) {
                    continue;
                }

                if ($disk->delete($path)) {
                    $deleted++;
                }
            }
        }

        $this->info("Deleted {$deleted} orphaned upload(s).");

        return self::SUCCESS;
    }
}
