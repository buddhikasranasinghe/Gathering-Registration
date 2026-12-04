<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Foundation\Uploads\DirectUploadUrlGenerator;
use App\Operations\Entities\Activity;
use App\Operations\IO\Http\Requests\CreateActivityDocumentUploadUrlRequest;
use Illuminate\Http\JsonResponse;

class CreateActivityDocumentUploadUrlController extends Controller
{
    public function __invoke(
        CreateActivityDocumentUploadUrlRequest $request,
        Activity $activity,
        DirectUploadUrlGenerator $urls,
    ): JsonResponse {
        return response()->json($urls->generate(
            $request->uploadPurpose(),
            $request->string('filename')->toString(),
            (string) $activity->getKey(),
        ));
    }
}
