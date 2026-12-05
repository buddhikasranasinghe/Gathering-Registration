<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Requests;

use App\Foundation\IO\Http\Requests\CreateUploadUrlRequest;
use App\Foundation\Uploads\UploadPurpose;
use App\Operations\Entities\Activity;

class CreateActivityDocumentUploadUrlRequest extends CreateUploadUrlRequest
{
    public function authorize(): bool
    {
        $activity = $this->route('activity');

        return $activity instanceof Activity
            && ($this->user()?->activeCanWorkOnActivity($activity) ?? false);
    }

    public function uploadPurpose(): UploadPurpose
    {
        return UploadPurpose::ActivityDocument;
    }

    public function uploadScope(): ?string
    {
        $activity = $this->route('activity');

        return $activity instanceof Activity ? (string) $activity->getKey() : null;
    }
}
