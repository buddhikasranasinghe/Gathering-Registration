<?php

declare(strict_types=1);

namespace App\Allocations\UseCases\Requests;

use App\Allocations\Entities\AllocationType;

final readonly class UpdateAllocationTypeRequest
{
    public function __construct(
        public AllocationType $allocationType,
        public string $name,
        public int $perAttendeeQuantity,
    ) {}
}
