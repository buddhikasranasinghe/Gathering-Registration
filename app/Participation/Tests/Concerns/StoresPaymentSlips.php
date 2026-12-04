<?php

declare(strict_types=1);

namespace App\Participation\Tests\Concerns;

use App\Foundation\Tests\Concerns\StoresDirectUploads;
use App\Foundation\Uploads\UploadPurpose;

/**
 * Writes a payment slip straight to the storage disk, the same way the browser
 * does after receiving a presigned upload URL.
 */
trait StoresPaymentSlips
{
    use StoresDirectUploads;

    protected function storeUploadedSlip(string $name = 'slip.pdf'): string
    {
        return $this->storeUploadedFile(UploadPurpose::PaymentSlip, $name);
    }
}
