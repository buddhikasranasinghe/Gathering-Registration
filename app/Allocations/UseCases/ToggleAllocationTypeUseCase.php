<?php

declare(strict_types=1);

namespace App\Allocations\UseCases;

use App\Allocations\Entities\AllocationType;

final class ToggleAllocationTypeUseCase
{
    public function handle(AllocationType $allocationType): AllocationType
    {
        $allocationType->update([
            'is_active' => ! $allocationType->is_active,
        ]);

        return $allocationType;
    }
}
