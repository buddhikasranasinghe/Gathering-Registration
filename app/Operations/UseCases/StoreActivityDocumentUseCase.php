<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Operations\Entities\ActivityDocument;
use App\Operations\Services\ActivityDocumentStorage;
use App\Operations\UseCases\Requests\StoreActivityDocumentRequest;
use Throwable;

final class StoreActivityDocumentUseCase
{
    public function __construct(private ActivityDocumentStorage $storage) {}

    /**
     * @throws Throwable
     */
    public function handle(StoreActivityDocumentRequest $request): ActivityDocument
    {
        $path = $this->storage->storeFromKey(
            $request->file->key,
            $request->activity->getKey(),
            'file_key',
        );

        try {
            return ActivityDocument::query()->create([
                'activity_id' => $request->activity->getKey(),
                'activity_expense_id' => $request->expenseId,
                'path' => $path,
                'disk' => config('filesystems.default'),
                'original_name' => $request->file->name,
                'uploaded_by' => $request->uploadedBy->getKey(),
                'uploaded_by_name' => $request->uploadedBy->name,
            ]);
        } catch (Throwable $exception) {
            $this->storage->delete($path);

            throw $exception;
        }
    }
}
