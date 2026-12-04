<?php

declare(strict_types=1);

namespace App\Participation\UseCases\Requests;

use App\Identity\Entities\User;
use App\Participation\Entities\Payment;

final readonly class UpdatePaymentRequest
{
    public function __construct(
        public Payment $payment,
        public User $updatedBy,
        public float $amount,
        public string $method,
        public \DateTimeInterface $paidAt,
        public ?string $slipKey,
        public bool $removeSlip,
    ) {}
}
