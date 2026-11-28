<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Operations\Entities\Vendor;
use App\Operations\UseCases\Requests\CreateVendorRequest;
use App\Operations\UseCases\Requests\SaveActivityVendorRequest;
use App\Operations\UseCases\Requests\UpdateVendorRequest;

final class SaveActivityVendorUseCase
{
    public function __construct(
        private CreateVendorUseCase $createVendor,
        private UpdateVendorUseCase $updateVendor,
    ) {}

    public function handle(SaveActivityVendorRequest $request): ?Vendor
    {
        if ($request->name === null) {
            return $request->vendorId === null
                ? null
                : Vendor::query()->findOrFail($request->vendorId);
        }

        if ($request->vendorId !== null) {
            return $this->updateVendor->handle(new UpdateVendorRequest(
                vendor: Vendor::query()->findOrFail($request->vendorId),
                name: $request->name,
                contactName: $request->contactName,
                phone: $request->phone,
                notes: $request->notes,
            ));
        }

        return $this->createVendor->handle(new CreateVendorRequest(
            name: $request->name,
            contactName: $request->contactName,
            phone: $request->phone,
            notes: $request->notes,
        ));
    }
}
