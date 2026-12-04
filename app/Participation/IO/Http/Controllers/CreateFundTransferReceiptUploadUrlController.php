<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Foundation\Uploads\DirectUploadUrlGenerator;
use App\Operations\Entities\Activity;
use App\Participation\IO\Http\Requests\CreateFundTransferReceiptUploadUrlRequest;
use Illuminate\Http\JsonResponse;

class CreateFundTransferReceiptUploadUrlController extends Controller
{
    public function __invoke(
        CreateFundTransferReceiptUploadUrlRequest $request,
        DirectUploadUrlGenerator $urls,
        ?Activity $activity = null,
    ): JsonResponse {
        return response()->json($urls->generate(
            $request->uploadPurpose(),
            $request->string('filename')->toString(),
            $activity === null ? null : (string) $activity->getKey(),
        ));
    }
}
