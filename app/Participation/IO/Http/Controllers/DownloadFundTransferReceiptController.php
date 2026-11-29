<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Participation\Entities\FundTransfer;
use App\Participation\Services\FundTransferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadFundTransferReceiptController extends Controller
{
    public function __invoke(
        Request $request,
        FundTransfer $fundTransfer,
        FundTransferService $transfers,
    ): StreamedResponse {
        /** @var User $user */
        $user = $request->user();

        abort_unless($transfers->canView($user, $fundTransfer), 403);
        abort_unless($fundTransfer->hasReceipt(), 404);

        $disk = Storage::disk();
        $path = $fundTransfer->receipt_path;

        abort_unless($disk->exists($path), 404);

        if ($request->boolean('download')) {
            return $disk->download($path, basename($path));
        }

        return $disk->response($path);
    }
}
