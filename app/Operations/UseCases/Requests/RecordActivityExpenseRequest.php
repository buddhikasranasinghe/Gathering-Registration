<?php

declare(strict_types=1);

namespace App\Operations\UseCases\Requests;

use App\Foundation\Uploads\PendingUpload;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ExpenseKind;
use App\Participation\Entities\PaymentMethod;

final readonly class RecordActivityExpenseRequest
{
    /**
     * @param  array<int, PendingUpload>  $documents
     */
    public function __construct(
        public Activity $activity,
        public float $amount,
        public ExpenseKind $kind,
        public \DateTimeInterface $paidAt,
        public PaymentMethod $method,
        public ?string $note,
        public User $recordedBy,
        public array $documents,
    ) {}
}
