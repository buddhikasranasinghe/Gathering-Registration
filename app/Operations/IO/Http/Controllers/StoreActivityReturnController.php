<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\IO\Http\Requests\StoreActivityReturnRequest;
use App\Participation\Entities\FundTransferMethod;
use App\Participation\Services\FundTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;

class StoreActivityReturnController extends Controller
{
    public function __invoke(
        StoreActivityReturnRequest $request,
        Activity $activity,
        FundTransferService $transfers,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        /** @var UploadedFile|null $receipt */
        $receipt = $request->file('receipt');

        $transfers->createFromActivity($activity, $user, [
            'toUserId' => (int) $request->input('to_user_id'),
            'amount' => (float) $request->input('amount'),
            'method' => FundTransferMethod::from($request->string('method')->toString()),
            'reference' => $request->filled('reference') ? $request->string('reference')->toString() : null,
            'receipt' => $receipt,
            'note' => $request->filled('note') ? $request->string('note')->toString() : null,
            'handedOverAt' => $request->date('handed_over_at'),
        ]);

        return redirect()
            ->route('operations.activities.show', $activity)
            ->with('status', 'Leftover money handed over. The treasurer must confirm it.');
    }
}
