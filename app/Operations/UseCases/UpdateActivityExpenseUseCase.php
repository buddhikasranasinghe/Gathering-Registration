<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Operations\Entities\ActivityExpense;
use App\Operations\UseCases\Requests\UpdateActivityExpenseRequest;

final class UpdateActivityExpenseUseCase
{
    public function handle(UpdateActivityExpenseRequest $request): ActivityExpense
    {
        $request->expense->fill([
            'amount' => $request->amount,
            'kind' => $request->kind,
            'paid_at' => $request->paidAt,
            'method' => $request->method,
            'note' => $request->note,
            'updated_by' => $request->updatedBy->getKey(),
            'updated_by_name' => $request->updatedBy->name,
        ])->save();

        return $request->expense->refresh();
    }
}
