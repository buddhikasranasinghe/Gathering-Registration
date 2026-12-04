<?php

declare(strict_types=1);

namespace App\Participation\Services;

use App\Foundation\Uploads\DirectUploadStorage;
use App\Foundation\Uploads\UploadPurpose;

final class PaymentSlipStorage
{
    public function __construct(private readonly DirectUploadStorage $uploads) {}

    /**
     * Moves a slip that was uploaded straight to the storage disk into its final
     * location, converting HEIC/HEIF images to JPEG along the way.
     */
    public function storeFromKey(string $key): string
    {
        return $this->uploads->claim($key, UploadPurpose::PaymentSlip, 'slip_key');
    }

    public function delete(?string $path): void
    {
        $this->uploads->delete($path);
    }
}
