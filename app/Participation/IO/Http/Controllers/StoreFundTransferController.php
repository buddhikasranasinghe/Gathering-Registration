<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransferMethod;
use App\Participation\IO\Http\Requests\StoreFundTransferRequest;
use App\Participation\Services\FundTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;

class StoreFundTransferController extends Controller
{
    public function __invoke(
        StoreFundTransferRequest $request,
        Batch $batch,
        FundTransferService $transfers,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        if ($user->isBatchScoped() && $user->batch_id !== $batch->getKey()) {
            abort(404);
        }

        /** @var UploadedFile|null $receipt */
        $receipt = $request->file('receipt');

        $transfers->create($batch, $user, [
            'toUserId' => (int) $request->input('to_user_id'),
            'activityId' => $request->filled('activity_id') ? (int) $request->input('activity_id') : null,
            'amount' => (float) $request->input('amount'),
            'method' => FundTransferMethod::from($request->string('method')->toString()),
            'reference' => $request->filled('reference') ? $request->string('reference')->toString() : null,
            'receipt' => $receipt,
            'note' => $request->filled('note') ? $request->string('note')->toString() : null,
            'handedOverAt' => $request->date('handed_over_at'),
        ]);

        return redirect()->route('treasury.batches.show', [
            'batch' => $batch,
            'section' => 'handovers',
            'direction' => 'send',
        ])->with('status', 'Handover recorded. The recipient must confirm it.');
    }
}
