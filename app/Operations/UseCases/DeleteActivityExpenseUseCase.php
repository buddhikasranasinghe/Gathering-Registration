<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Operations\Entities\ActivityExpense;
use App\Operations\Services\ActivityDocumentStorage;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DeleteActivityExpenseUseCase
{
    public function __construct(private ActivityDocumentStorage $storage) {}

    /**
     * @throws Throwable
     */
    public function handle(ActivityExpense $expense): void
    {
        $documents = $expense->documents()->get();

        DB::transaction(fn (): ?bool => $expense->delete());

        foreach ($documents as $document) {
            $this->storage->delete($document->path);
        }
    }
}
