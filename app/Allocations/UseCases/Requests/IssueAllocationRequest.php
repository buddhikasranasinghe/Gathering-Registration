<?php

declare(strict_types=1);

namespace App\Allocations\UseCases\Requests;

use App\Identity\Entities\User;

final readonly class IssueAllocationRequest
{
    public function __construct(
        public string $ticketNumber,
        public ?int $allocationTypeId,
        public int $quantity,
        public bool $all,
        public User $issuedBy,
    ) {}
}
