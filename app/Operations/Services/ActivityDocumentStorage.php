<?php

declare(strict_types=1);

namespace App\Operations\Services;

use App\Foundation\Uploads\DirectUploadStorage;
use App\Foundation\Uploads\UploadPurpose;

final class ActivityDocumentStorage
{
    public const ACCEPT = '.pdf,.jpg,.jpeg,.png,.heic,.heif';

    public function __construct(private readonly DirectUploadStorage $uploads) {}

    public function storeFromKey(string $key, int $activityId, string $errorField = 'file_key'): string
    {
        return $this->uploads->claim(
            $key,
            UploadPurpose::ActivityDocument,
            $errorField,
            (string) $activityId,
        );
    }

    public function delete(?string $path): void
    {
        $this->uploads->delete($path);
    }
}
