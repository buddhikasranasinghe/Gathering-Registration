<?php

declare(strict_types=1);

namespace App\Operations\UseCases\Requests;

use App\Operations\Entities\Vendor;

final readonly class UpdateVendorRequest
{
    public function __construct(
        public Vendor $vendor,
        public string $name,
        public ?string $contactName,
        public ?string $phone,
        public ?string $notes,
    ) {}
}
