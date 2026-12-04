<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Foundation\Uploads\DirectUploadUrlGenerator;
use App\Participation\IO\Http\Requests\CreatePaymentSlipUploadUrlRequest;
use Illuminate\Http\JsonResponse;

class CreatePaymentSlipUploadUrlController extends Controller
{
    public function __invoke(
        CreatePaymentSlipUploadUrlRequest $request,
        DirectUploadUrlGenerator $urls,
    ): JsonResponse {
        return response()->json($urls->generate(
            $request->uploadPurpose(),
            $request->string('filename')->toString(),
            $request->uploadScope(),
        ));
    }
}
