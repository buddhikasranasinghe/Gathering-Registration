<?php

declare(strict_types=1);

namespace App\Foundation\Uploads;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DirectUploadUrlGenerator
{
    /**
     * @return array{key: string, url: string, headers: array<string, string>}
     */
    public function generate(UploadPurpose $purpose, string $filename, ?string $scope = null): array
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $key = $purpose->incomingDirectory($scope).'/'.Str::uuid().'.'.$extension;

        // Let the browser send the file straight to the storage disk. Uploads
        // that pass through the web server are buffered to disk first, which
        // fails when the server's temporary directory is not available.
        $upload = Storage::disk()->temporaryUploadUrl(
            $key,
            now()->addMinutes(10),
            ['ContentType' => $purpose->contentType($extension)],
        );

        return [
            'key' => $key,
            'url' => $upload['url'],
            'headers' => $upload['headers'] ?? [],
        ];
    }
}
