<?php

declare(strict_types=1);

namespace App\Participation\Services;

use App\Foundation\Uploads\DirectUploadStorage;
use App\Foundation\Uploads\UploadPurpose;

final class FundTransferReceiptStorage
{
    public function __construct(private readonly DirectUploadStorage $uploads) {}

    public function storeFromKey(string $key): string
    {
        return $this->uploads->claim($key, UploadPurpose::FundTransferReceipt, 'receipt_key');
    }

    public function delete(?string $path): void
    {
        $this->uploads->delete($path);
    }
}
