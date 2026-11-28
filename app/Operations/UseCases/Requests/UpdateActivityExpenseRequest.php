<?php

declare(strict_types=1);

namespace App\Operations\UseCases\Requests;

use App\Identity\Entities\User;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Entities\ExpenseKind;
use App\Participation\Entities\PaymentMethod;

final readonly class UpdateActivityExpenseRequest
{
    public function __construct(
        public ActivityExpense $expense,
        public float $amount,
        public ExpenseKind $kind,
        public \DateTimeInterface $paidAt,
        public PaymentMethod $method,
        public ?string $note,
        public User $updatedBy,
    ) {}
}
