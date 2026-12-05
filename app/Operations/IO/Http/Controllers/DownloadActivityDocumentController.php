<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadActivityDocumentController extends Controller
{
    public function __invoke(
        Request $request,
        Activity $activity,
        ActivityDocument $document,
    ): StreamedResponse {
        abort_unless($request->user()->activeCanWorkOnActivity($activity), 403);

        if ($document->activity_id !== $activity->getKey()) {
            abort(404);
        }

        $disk = Storage::disk($document->disk ?? config('filesystems.default'));

        if (! $disk->exists($document->path)) {
            abort(404);
        }

        if ($request->boolean('download')) {
            return $disk->download($document->path, $document->displayName());
        }

        return $disk->response($document->path);
    }
}
