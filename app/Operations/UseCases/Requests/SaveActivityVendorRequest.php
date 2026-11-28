<?php

declare(strict_types=1);

namespace App\Operations\UseCases\Requests;

final readonly class SaveActivityVendorRequest
{
    public function __construct(
        public ?int $vendorId,
        public ?string $name,
        public ?string $contactName,
        public ?string $phone,
        public ?string $notes,
    ) {}
}
