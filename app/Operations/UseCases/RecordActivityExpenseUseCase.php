<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Operations\Entities\ActivityDocument;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Services\ActivityDocumentStorage;
use App\Operations\UseCases\Requests\RecordActivityExpenseRequest;
use App\Participation\Services\FundTransferService;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RecordActivityExpenseUseCase
{
    public function __construct(
        private readonly ActivityDocumentStorage $storage,
        private readonly FundTransferService $transfers,
    ) {}

    /**
     * @throws Throwable
     */
    public function handle(RecordActivityExpenseRequest $request): ActivityExpense
    {
        $stored = [];

        try {
            foreach ($request->documents as $index => $upload) {
                $stored[] = [
                    'path' => $this->storage->storeFromKey(
                        $upload->key,
                        $request->activity->getKey(),
                        "document_keys.{$index}",
                    ),
                    'original_name' => $upload->name,
                ];
            }
        } catch (Throwable $exception) {
            foreach ($stored as $document) {
                $this->storage->delete($document['path']);
            }

            throw $exception;
        }

        try {
            return DB::transaction(function () use ($request, $stored): ActivityExpense {
                $this->transfers->fundActivityExpense(
                    $request->activity,
                    $request->recordedBy,
                    $request->amount,
                    $request->paidAt,
                );

                $expense = ActivityExpense::query()->create([
                    'activity_id' => $request->activity->getKey(),
                    'amount' => $request->amount,
                    'kind' => $request->kind,
                    'paid_at' => $request->paidAt,
                    'method' => $request->method,
                    'note' => $request->note,
                    'recorded_by' => $request->recordedBy->getKey(),
                    'recorded_by_name' => $request->recordedBy->name,
                ]);

                foreach ($stored as $document) {
                    ActivityDocument::query()->create([
                        'activity_id' => $request->activity->getKey(),
                        'activity_expense_id' => $expense->getKey(),
                        'path' => $document['path'],
                        'disk' => config('filesystems.default'),
                        'original_name' => $document['original_name'],
                        'uploaded_by' => $request->recordedBy->getKey(),
                        'uploaded_by_name' => $request->recordedBy->name,
                    ]);
                }

                return $expense;
            });
        } catch (Throwable $exception) {
            foreach ($stored as $document) {
                $this->storage->delete($document['path']);
            }

            throw $exception;
        }
    }
}
