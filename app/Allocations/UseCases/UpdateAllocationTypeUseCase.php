<?php

declare(strict_types=1);

namespace App\Allocations\UseCases;

use App\Allocations\Entities\AllocationType;
use App\Allocations\UseCases\Requests\UpdateAllocationTypeRequest;

final class UpdateAllocationTypeUseCase
{
    public function handle(UpdateAllocationTypeRequest $request): AllocationType
    {
        $allocationType = $request->allocationType;

        $allocationType->update([
            'name' => $request->name,
            'per_attendee_quantity' => $request->perAttendeeQuantity,
        ]);

        return $allocationType;
    }
}
