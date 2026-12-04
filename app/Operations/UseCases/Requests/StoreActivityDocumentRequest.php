<?php

declare(strict_types=1);

namespace App\Operations\UseCases\Requests;

use App\Foundation\Uploads\PendingUpload;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;

final readonly class StoreActivityDocumentRequest
{
    public function __construct(
        public Activity $activity,
        public ?int $expenseId,
        public PendingUpload $file,
        public User $uploadedBy,
    ) {}
}
