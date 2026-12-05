<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Foundation\Uploads\PendingUpload;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Entities\ExpenseKind;
use App\Operations\IO\Http\Requests\StoreActivityExpenseRequest;
use App\Operations\IO\Http\Requests\UpdateActivityExpenseRequest;
use App\Operations\UseCases\DeleteActivityExpenseUseCase;
use App\Operations\UseCases\RecordActivityExpenseUseCase;
use App\Operations\UseCases\Requests\RecordActivityExpenseRequest as RecordExpense;
use App\Operations\UseCases\Requests\UpdateActivityExpenseRequest as UpdateExpense;
use App\Operations\UseCases\UpdateActivityExpenseUseCase;
use App\Participation\Entities\PaymentMethod;
use Illuminate\Http\RedirectResponse;

class ActivityExpenseController extends Controller
{
    public function store(
        StoreActivityExpenseRequest $request,
        Activity $activity,
        RecordActivityExpenseUseCase $recordExpense,
    ): RedirectResponse {
        $recordExpense->handle(new RecordExpense(
            activity: $activity,
            amount: (float) $request->input('amount'),
            kind: ExpenseKind::from($request->string('kind')->toString()),
            paidAt: $request->date('paid_at'),
            method: PaymentMethod::from($request->string('method')->toString()),
            note: $request->filled('note') ? $request->string('note')->toString() : null,
            recordedBy: $request->user(),
            documents: $this->pendingDocuments($request->all()),
        ));

        return redirect()
            ->route('operations.activities.show', $activity)
            ->with('status', 'The payment was recorded.');
    }

    public function update(
        UpdateActivityExpenseRequest $request,
        Activity $activity,
        ActivityExpense $expense,
        UpdateActivityExpenseUseCase $updateExpense,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $updateExpense->handle(new UpdateExpense(
            expense: $expense,
            amount: (float) $request->input('amount'),
            kind: ExpenseKind::from($request->string('kind')->toString()),
            paidAt: $request->date('paid_at'),
            method: PaymentMethod::from($request->string('method')->toString()),
            note: $request->filled('note') ? $request->string('note')->toString() : null,
            updatedBy: $user,
        ));

        return redirect()
            ->route('operations.activities.show', $activity)
            ->with('status', 'The payment was updated.');
    }

    public function destroy(
        Activity $activity,
        ActivityExpense $expense,
        DeleteActivityExpenseUseCase $deleteExpense,
    ): RedirectResponse {
        abort_unless(request()->user()->activeCanWorkOnActivity($activity), 403);

        if ($expense->activity_id !== $activity->getKey()) {
            abort(404);
        }

        $deleteExpense->handle($expense);

        return redirect()
            ->route('operations.activities.show', $activity)
            ->with('status', 'The payment was deleted.');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<int, PendingUpload>
     */
    private function pendingDocuments(array $input): array
    {
        $keys = is_array($input['document_keys'] ?? null) ? $input['document_keys'] : [];
        $names = is_array($input['document_names'] ?? null) ? $input['document_names'] : [];
        $documents = [];

        foreach ($keys as $index => $key) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            $name = $names[$index] ?? null;

            $documents[] = new PendingUpload(
                $key,
                is_string($name) && $name !== '' ? $name : basename($key),
            );
        }

        return $documents;
    }
}
