<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Requests;

use App\Foundation\IO\Http\Requests\CreateUploadUrlRequest;
use App\Foundation\Uploads\UploadPurpose;
use App\Operations\Entities\Activity;

class CreateFundTransferReceiptUploadUrlRequest extends CreateUploadUrlRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $activity = $this->route('activity');

        if ($user === null) {
            return false;
        }

        if ($activity instanceof Activity) {
            return $user->activeCanWorkOnActivity($activity);
        }

        return $user->isAdministrator();
    }

    public function uploadPurpose(): UploadPurpose
    {
        return UploadPurpose::FundTransferReceipt;
    }
}
