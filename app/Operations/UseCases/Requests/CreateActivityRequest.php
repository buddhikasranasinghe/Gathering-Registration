<?php

declare(strict_types=1);

namespace App\Operations\UseCases\Requests;

final readonly class CreateActivityRequest
{
    public function __construct(
        public string $name,
        public ?\DateTimeInterface $scheduledAt,
        public float $budgetAmount,
        public ?float $agreedAmount,
        public ?int $vendorId,
        public ?string $notes,
        public int $createdBy,
    ) {}
}
