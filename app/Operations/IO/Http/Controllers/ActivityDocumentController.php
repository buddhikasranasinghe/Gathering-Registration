<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Foundation\Uploads\PendingUpload;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityDocument;
use App\Operations\IO\Http\Requests\StoreActivityDocumentRequest;
use App\Operations\UseCases\DeleteActivityDocumentUseCase;
use App\Operations\UseCases\Requests\StoreActivityDocumentRequest as StoreDocument;
use App\Operations\UseCases\StoreActivityDocumentUseCase;
use Illuminate\Http\RedirectResponse;

class ActivityDocumentController extends Controller
{
    public function store(
        StoreActivityDocumentRequest $request,
        Activity $activity,
        StoreActivityDocumentUseCase $storeDocument,
    ): RedirectResponse {
        $storeDocument->handle(new StoreDocument(
            activity: $activity,
            expenseId: $request->filled('expense_id') ? (int) $request->input('expense_id') : null,
            file: new PendingUpload(
                $request->string('file_key')->toString(),
                $request->string('file_name')->toString(),
            ),
            uploadedBy: $request->user(),
        ));

        return redirect()
            ->route('operations.activities.show', $activity)
            ->with('status', 'The document was uploaded.');
    }

    public function destroy(
        Activity $activity,
        ActivityDocument $document,
        DeleteActivityDocumentUseCase $deleteDocument,
    ): RedirectResponse {
        abort_unless(request()->user()->activeCanWorkOnActivity($activity), 403);

        if ($document->activity_id !== $activity->getKey()) {
            abort(404);
        }

        $deleteDocument->handle($document);

        return redirect()
            ->route('operations.activities.show', $activity)
            ->with('status', 'The document was deleted.');
    }
}
