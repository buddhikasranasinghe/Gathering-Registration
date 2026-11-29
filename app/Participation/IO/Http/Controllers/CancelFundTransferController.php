<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Participation\Entities\FundTransfer;
use App\Participation\Services\FundTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CancelFundTransferController extends Controller
{
    public function __invoke(
        Request $request,
        FundTransfer $fundTransfer,
        FundTransferService $transfers,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        abort_unless($fundTransfer->from_user_id === $user->getKey(), 403);
        abort_unless($fundTransfer->isPending(), 422, 'This handover is no longer pending.');

        $transfers->cancel($fundTransfer, $user);

        return redirect()
            ->route('treasury.batches.show', $fundTransfer->batch_id)
            ->with('status', 'Handover cancelled.');
    }
}
