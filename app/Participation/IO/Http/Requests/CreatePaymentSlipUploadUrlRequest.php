<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Requests;

use App\Foundation\IO\Http\Requests\CreateUploadUrlRequest;
use App\Foundation\Uploads\UploadPurpose;

class CreatePaymentSlipUploadUrlRequest extends CreateUploadUrlRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdministrator() ?? false;
    }

    public function uploadPurpose(): UploadPurpose
    {
        return UploadPurpose::PaymentSlip;
    }
}
