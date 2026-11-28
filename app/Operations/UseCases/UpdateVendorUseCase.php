<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Operations\Entities\Vendor;
use App\Operations\UseCases\Requests\UpdateVendorRequest;

final class UpdateVendorUseCase
{
    public function handle(UpdateVendorRequest $request): Vendor
    {
        $request->vendor->fill([
            'name' => $request->name,
            'contact_name' => $request->contactName,
            'phone' => $request->phone,
            'notes' => $request->notes,
        ])->save();

        return $request->vendor->refresh();
    }
}
