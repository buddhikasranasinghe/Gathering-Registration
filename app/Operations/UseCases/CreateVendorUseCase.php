<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Operations\Entities\Vendor;
use App\Operations\UseCases\Requests\CreateVendorRequest;

final class CreateVendorUseCase
{
    public function handle(CreateVendorRequest $request): Vendor
    {
        return Vendor::query()->create([
            'name' => $request->name,
            'contact_name' => $request->contactName,
            'phone' => $request->phone,
            'notes' => $request->notes,
        ]);
    }
}
