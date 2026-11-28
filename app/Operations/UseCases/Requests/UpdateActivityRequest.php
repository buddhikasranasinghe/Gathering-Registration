<?php

declare(strict_types=1);

namespace App\Operations\UseCases\Requests;

use App\Operations\Entities\Activity;

final readonly class UpdateActivityRequest
{
    public function __construct(
        public Activity $activity,
        public string $name,
        public ?\DateTimeInterface $scheduledAt,
        public float $budgetAmount,
        public ?float $agreedAmount,
        public ?int $vendorId,
        public ?string $notes,
    ) {}
}
