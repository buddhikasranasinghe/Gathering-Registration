<?php

declare(strict_types=1);

namespace App\Operations\UseCases\Requests;

use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use Illuminate\Http\UploadedFile;

final readonly class StoreActivityDocumentRequest
{
    public function __construct(
        public Activity $activity,
        public ?int $expenseId,
        public UploadedFile $file,
        public User $uploadedBy,
    ) {}
}
