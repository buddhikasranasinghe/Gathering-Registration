<?php

declare(strict_types=1);

namespace App\Operations\UseCases\Requests;

final readonly class CreateVendorRequest
{
    public function __construct(
        public string $name,
        public ?string $contactName,
        public ?string $phone,
        public ?string $notes,
    ) {}
}
