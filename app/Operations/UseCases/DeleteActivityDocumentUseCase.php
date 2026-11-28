<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Operations\Entities\ActivityDocument;
use App\Operations\Services\ActivityDocumentStorage;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DeleteActivityDocumentUseCase
{
    public function __construct(private ActivityDocumentStorage $storage) {}

    /**
     * @throws Throwable
     */
    public function handle(ActivityDocument $document): void
    {
        DB::transaction(fn (): ?bool => $document->delete());

        $this->storage->delete($document->path);
    }
}
