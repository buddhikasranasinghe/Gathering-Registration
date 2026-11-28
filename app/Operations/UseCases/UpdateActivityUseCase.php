<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Operations\Entities\Activity;
use App\Operations\UseCases\Requests\UpdateActivityRequest;

final class UpdateActivityUseCase
{
    public function handle(UpdateActivityRequest $request): Activity
    {
        $request->activity->fill([
            'name' => $request->name,
            'scheduled_at' => $request->scheduledAt,
            'budget_amount' => $request->budgetAmount,
            'agreed_amount' => $request->agreedAmount,
            'vendor_id' => $request->vendorId,
            'notes' => $request->notes,
        ])->save();

        return $request->activity->refresh();
    }
}
