<?php

declare(strict_types=1);

namespace App\Foundation\Tests\Concerns;

use App\Foundation\Uploads\UploadPurpose;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Writes files straight to the storage disk, the same way the browser does
 * after receiving a presigned upload URL.
 */
trait StoresDirectUploads
{
    protected function storeUploadedFile(
        UploadPurpose $purpose,
        string $name,
        ?string $scope = null,
    ): string {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $key = $purpose->incomingDirectory($scope).'/'.Str::uuid().'.'.$extension;

        Storage::disk()->put($key, $this->uploadContents($extension));

        return $key;
    }

    protected function storeUploadedSpreadsheet(string $contents, string $name = 'participants.csv'): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $key = UploadPurpose::ParticipantSpreadsheet->incomingDirectory().'/'.Str::uuid().'.'.$extension;

        Storage::disk()->put($key, $contents);

        return $key;
    }

    protected function uploadContents(string $extension): string
    {
        return match ($extension) {
            'pdf' => "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
                ."2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
                ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 100 100]>>endobj\n"
                ."trailer<</Root 1 0 R>>\n%%EOF",
            'png' => base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=',
                true,
            ),
            'jpg', 'jpeg' => base64_decode(
                '/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2NjIpLCBxdWFsaXR5ID0gODAK/9sAQwAGBAUGBQQGBgUGBwcGCAoQCgoJCQoUDg8MEBcUGBgXFBYWGh0lHxobIxwWFiAsICMmJykqKRkfLTAtKDAlKCko/9sAQwEHBwcKCAoTCgoTKBoWGigoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgoKCgo/8AAEQgAAgACAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A+VKKKKAP/9k=',
                true,
            ),
            'heic', 'heif' => (string) file_get_contents(base_path('app/Participation/Tests/Fixtures/sample.heic')),
            default => 'not a valid upload',
        };
    }

    /**
     * `Storage::fake()` hands out a placeholder upload URL, so point it at the
     * framework route that the served local disk uses in development.
     */
    protected function fakeUploadDisk(): void
    {
        Storage::fake('local');

        Storage::disk()->buildTemporaryUploadUrlsUsing(
            fn (string $path, \DateTimeInterface $expiration): array => [
                'url' => URL::temporarySignedRoute(
                    'storage.local.upload',
                    $expiration,
                    ['path' => $path, 'upload' => true],
                    absolute: false,
                ),
                'headers' => [],
            ],
        );
    }

    protected function keyFromUrl(string $url): string
    {
        return Str::after((string) parse_url($url, PHP_URL_PATH), '/storage/');
    }
}
