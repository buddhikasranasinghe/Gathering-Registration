<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Operations\Entities\ActivityExpense;
use App\Operations\UseCases\Requests\UpdateActivityExpenseRequest;
use App\Participation\Services\FundTransferService;
use Illuminate\Support\Facades\DB;

final class UpdateActivityExpenseUseCase
{
    public function __construct(private readonly FundTransferService $transfers) {}

    public function handle(UpdateActivityExpenseRequest $request): ActivityExpense
    {
        return DB::transaction(function () use ($request): ActivityExpense {
            $increase = round($request->amount - (float) $request->expense->amount, 2);

            if ($increase > 0.0) {
                $this->transfers->fundActivityExpense(
                    $request->expense->activity,
                    $request->updatedBy,
                    $increase,
                    $request->paidAt,
                );
            }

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
        });
    }
}
