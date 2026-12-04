<?php

declare(strict_types=1);

namespace App\Foundation\Uploads;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Imagick;
use Throwable;

final class DirectUploadStorage
{
    /**
     * @var array<int, string>
     */
    private const HEIC_MIME_TYPES = ['image/heic', 'image/heif', 'image/heic-sequence'];

    /**
     * Moves a file that was uploaded straight to the storage disk into its final
     * location, converting HEIC/HEIF images to JPEG along the way.
     */
    public function claim(
        string $key,
        UploadPurpose $purpose,
        string $errorField,
        ?string $scope = null,
    ): string {
        $startedAt = hrtime(true);
        $disk = Storage::disk();
        [$extension, $mimeType, $isHeic, $sizeBytes] = $this->inspect($key, $purpose, $errorField);

        $path = $purpose->directory().'/'.Str::uuid().'.'.($isHeic ? 'jpg' : $extension);
        $conversionMs = 0;
        $storageStartedAt = hrtime(true);

        if ($isHeic) {
            $conversionStartedAt = hrtime(true);
            $contents = $this->convertHeicToJpeg(
                $this->downloadToTemporaryFile($key, $purpose, $errorField),
                $purpose,
                $errorField,
            );
            $conversionMs = $this->elapsedMilliseconds($conversionStartedAt);

            $storageStartedAt = hrtime(true);
            $stored = $disk->put($path, $contents);
        } else {
            $stored = $disk->move($key, $path);
        }

        if (! $stored) {
            throw ValidationException::withMessages([
                $errorField => "The {$purpose->label()} could not be stored. Please try again.",
            ]);
        }

        if ($isHeic) {
            $disk->delete($key);
        }

        Log::info('Uploaded file stored', [
            'purpose' => $purpose->value,
            'disk' => config('filesystems.default'),
            'size_bytes' => $sizeBytes,
            'extension' => $extension,
            'mime_type' => $mimeType,
            'heic' => $isHeic,
            'conversion_ms' => $conversionMs,
            'storage_ms' => $this->elapsedMilliseconds($storageStartedAt),
            'total_ms' => $this->elapsedMilliseconds($startedAt),
        ]);

        return $path;
    }

    /**
     * Copies a validated upload to a temporary file so it can be read in place
     * without keeping it on the storage disk.
     */
    public function copyToTemporaryFile(string $key, UploadPurpose $purpose, string $errorField): string
    {
        $this->inspect($key, $purpose, $errorField);

        return $this->downloadToTemporaryFile($key, $purpose, $errorField);
    }

    public function delete(?string $path): void
    {
        if ($path !== null) {
            Storage::disk()->delete($path);
        }
    }

    /**
     * @return array{0: string, 1: ?string, 2: bool, 3: int}
     */
    private function inspect(string $key, UploadPurpose $purpose, string $errorField): array
    {
        $disk = Storage::disk();
        $extension = strtolower(pathinfo($key, PATHINFO_EXTENSION));

        if (! in_array($extension, $purpose->extensions(), true) || ! $disk->exists($key)) {
            throw ValidationException::withMessages([
                $errorField => "The {$purpose->label()} could not be found. Please choose the file again.",
            ]);
        }

        $sizeBytes = (int) $disk->size($key);

        if ($sizeBytes > $purpose->maxBytes()) {
            throw ValidationException::withMessages([
                $errorField => "The {$purpose->label()} must be 5 MB or smaller.",
            ]);
        }

        $mimeType = $this->detectMimeType($key);
        $isHeic = $purpose->supportsHeic()
            && (in_array($extension, $purpose->heicExtensions(), true)
                || in_array($mimeType, self::HEIC_MIME_TYPES, true));

        if (! $isHeic) {
            $allowedMimeTypes = $purpose->allowedMimeTypes($extension);

            if ($allowedMimeTypes === [] || ! in_array($mimeType, $allowedMimeTypes, true)) {
                $disk->delete($key);

                throw ValidationException::withMessages([
                    $errorField => $this->typeErrorMessage($purpose),
                ]);
            }
        }

        return [$extension, $mimeType, $isHeic, $sizeBytes];
    }

    private function typeErrorMessage(UploadPurpose $purpose): string
    {
        $extensions = array_map(static fn (string $extension): string => strtoupper($extension), $purpose->extensions());

        return "The {$purpose->label()} must be a ".implode(', ', $extensions).' file.';
    }

    private function detectMimeType(string $key): ?string
    {
        $stream = Storage::disk()->readStream($key);

        if ($stream === false) {
            return null;
        }

        try {
            $header = (string) fread($stream, 1024);
        } finally {
            fclose($stream);
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($header);

        return $mimeType === false ? null : $mimeType;
    }

    private function downloadToTemporaryFile(string $key, UploadPurpose $purpose, string $errorField): string
    {
        $contents = Storage::disk()->get($key);

        if ($contents === null) {
            throw ValidationException::withMessages([
                $errorField => "The {$purpose->label()} could not be read. Please choose the file again.",
            ]);
        }

        $path = tempnam(sys_get_temp_dir(), 'direct-upload-');

        if ($path === false || file_put_contents($path, $contents) === false) {
            throw ValidationException::withMessages([
                $errorField => "The {$purpose->label()} could not be read. Please try again.",
            ]);
        }

        return $path;
    }

    private function convertHeicToJpeg(string $source, UploadPurpose $purpose, string $errorField): string
    {
        try {
            $converted = $this->convertWithImagick($source);

            if ($converted !== null) {
                return $converted;
            }

            return $this->convertWithImageMagickCommand($source, $purpose, $errorField);
        } finally {
            @unlink($source);
        }
    }

    private function convertWithImagick(string $source): ?string
    {
        if (! extension_loaded('imagick')) {
            return null;
        }

        try {
            $image = new Imagick($source);
            $image->autoOrient();
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality(90);
            $contents = $image->getImageBlob();
            $image->clear();

            return $contents;
        } catch (Throwable) {
            return null;
        }
    }

    private function convertWithImageMagickCommand(string $source, UploadPurpose $purpose, string $errorField): string
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'direct-upload-');

        if ($temporaryPath === false) {
            throw $this->conversionFailed($purpose, $errorField);
        }

        $targetPath = $temporaryPath.'.jpg';

        try {
            foreach (['magick', 'convert'] as $binary) {
                $process = Process::run([
                    $binary,
                    $source,
                    '-auto-orient',
                    '-quality',
                    '90',
                    $targetPath,
                ]);

                if ($process->failed() || ! is_file($targetPath)) {
                    @unlink($targetPath);

                    continue;
                }

                $contents = file_get_contents($targetPath);

                if ($contents !== false) {
                    return $contents;
                }

                @unlink($targetPath);
            }

            throw $this->conversionFailed($purpose, $errorField);
        } finally {
            @unlink($temporaryPath);
            @unlink($targetPath);
        }
    }

    private function elapsedMilliseconds(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }

    private function conversionFailed(UploadPurpose $purpose, string $errorField): ValidationException
    {
        return ValidationException::withMessages([
            $errorField => "The HEIC {$purpose->label()} could not be converted. Please upload a JPEG, PNG, or PDF instead.",
        ]);
    }
}
