<?php

declare(strict_types=1);

namespace App\Participation\Services;

use App\Foundation\Uploads\DirectUploadStorage;
use App\Foundation\Uploads\UploadPurpose;

final class ParticipantImportStorage
{
    public function __construct(private readonly DirectUploadStorage $uploads) {}

    /**
     * Copies an uploaded spreadsheet to a temporary file so PhpSpreadsheet can
     * read it, without keeping the original on the storage disk.
     */
    public function temporaryPath(string $key): string
    {
        return $this->uploads->copyToTemporaryFile(
            $key,
            UploadPurpose::ParticipantSpreadsheet,
            'file_key',
        );
    }

    public function delete(?string $path): void
    {
        $this->uploads->delete($path);
    }
}
