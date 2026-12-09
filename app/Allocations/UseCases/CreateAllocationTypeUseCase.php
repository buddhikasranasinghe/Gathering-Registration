<?php

declare(strict_types=1);

namespace App\Allocations\UseCases;

use App\Allocations\Entities\AllocationType;
use App\Allocations\UseCases\Requests\CreateAllocationTypeRequest;

final class CreateAllocationTypeUseCase
{
    public function handle(CreateAllocationTypeRequest $request): AllocationType
    {
        return AllocationType::query()->create([
            'name' => $request->name,
            'per_attendee_quantity' => $request->perAttendeeQuantity,
        ]);
    }
}
