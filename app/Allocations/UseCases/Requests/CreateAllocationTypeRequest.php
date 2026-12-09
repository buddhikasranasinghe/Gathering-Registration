<?php

declare(strict_types=1);

namespace App\Allocations\UseCases\Requests;

final readonly class CreateAllocationTypeRequest
{
    public function __construct(
        public string $name,
        public int $perAttendeeQuantity,
    ) {}
}
