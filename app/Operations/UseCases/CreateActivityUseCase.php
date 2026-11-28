<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Operations\Entities\Activity;
use App\Operations\UseCases\Requests\CreateActivityRequest;

final class CreateActivityUseCase
{
    public function handle(CreateActivityRequest $request): Activity
    {
        return Activity::query()->create([
            'name' => $request->name,
            'scheduled_at' => $request->scheduledAt,
            'budget_amount' => $request->budgetAmount,
            'agreed_amount' => $request->agreedAmount,
            'vendor_id' => $request->vendorId,
            'notes' => $request->notes,
            'created_by' => $request->createdBy,
        ]);
    }
}
