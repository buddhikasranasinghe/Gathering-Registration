<?php

declare(strict_types=1);

namespace App\Participation\UseCases;

use App\Foundation\Uploads\PendingUpload;
use App\Identity\Entities\User;
use App\Participation\Entities\ImportStatus;
use App\Participation\Entities\ParticipantImportRun;
use App\Participation\Exceptions\ParticipantImportAlreadyRunningException;
use App\Participation\Services\ParticipantImportStorage;
use App\Participation\Services\UploadedParticipantFileReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class ImportUploadedParticipantsUseCase
{
    public function __construct(
        private readonly UploadedParticipantFileReader $reader,
        private readonly ParticipantImportStorage $files,
        private readonly ImportParticipantRowsUseCase $importRows,
    ) {}

    /**
     * @throws Throwable
     */
    public function handle(User $requestedBy, PendingUpload $upload): ParticipantImportRun
    {
        $path = $this->files->temporaryPath($upload->key);

        try {
            $run = $this->createRun($requestedBy, Str::limit($upload->name, 255, ''));

            try {
                $this->importRows->handle(
                    $run,
                    $this->reader->rows($path, strtolower(pathinfo($upload->name, PATHINFO_EXTENSION))),
                );
            } catch (Throwable $exception) {
                if (! $run->hasFailed()) {
                    $run->markFailed($exception->getMessage());
                }

                throw $exception;
            }

            return $run->refresh();
        } finally {
            @unlink($path);
            $this->files->delete($upload->key);
        }
    }

    /**
     * @throws ParticipantImportAlreadyRunningException
     */
    private function createRun(User $requestedBy, string $sourceName): ParticipantImportRun
    {
        return DB::transaction(function () use ($requestedBy, $sourceName): ParticipantImportRun {
            $active = ParticipantImportRun::query()
                ->where('status', ImportStatus::Running)
                ->lockForUpdate()
                ->exists();

            if ($active) {
                throw new ParticipantImportAlreadyRunningException;
            }

            return ParticipantImportRun::query()->create([
                'requested_by' => $requestedBy->getKey(),
                'source_name' => $sourceName,
                'status' => ImportStatus::Running,
                'started_at' => now(),
            ]);
        });
    }
}
