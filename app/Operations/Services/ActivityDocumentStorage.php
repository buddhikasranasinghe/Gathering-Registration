<?php

declare(strict_types=1);

namespace App\Operations\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Imagick;
use Throwable;

final class ActivityDocumentStorage
{
    public const ACCEPT = '.pdf,.jpg,.jpeg,.png,.heic,.heif';

    public const MIMES = 'pdf,jpg,jpeg,png,heic,heif';

    /**
     * @var array<int, string>
     */
    private const HEIC_EXTENSIONS = ['heic', 'heif'];

    /**
     * @var array<int, string>
     */
    private const HEIC_MIME_TYPES = ['image/heic', 'image/heif'];

    public function store(UploadedFile $file): string
    {
        if ($this->isHeic($file)) {
            $contents = $this->convertHeicToJpeg($file->getRealPath());
            $path = 'activity-documents/'.Str::uuid().'.jpg';

            if (! Storage::disk()->put($path, $contents)) {
                throw ValidationException::withMessages([
                    'document' => 'The document could not be stored. Please try again.',
                ]);
            }

            return $path;
        }

        return $file->store('activity-documents');
    }

    public function delete(?string $path): void
    {
        if ($path !== null) {
            Storage::disk()->delete($path);
        }
    }

    private function isHeic(UploadedFile $file): bool
    {
        return in_array(strtolower($file->getClientOriginalExtension()), self::HEIC_EXTENSIONS, true)
            || in_array(strtolower($file->getMimeType() ?? ''), self::HEIC_MIME_TYPES, true);
    }

    private function convertHeicToJpeg(string $source): string
    {
        $converted = $this->convertWithImagick($source);

        if ($converted !== null) {
            return $converted;
        }

        return $this->convertWithImageMagickCommand($source);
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

    private function convertWithImageMagickCommand(string $source): string
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'activity-document-');

        if ($temporaryPath === false) {
            throw $this->conversionFailed();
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

            throw $this->conversionFailed();
        } finally {
            @unlink($temporaryPath);
            @unlink($targetPath);
        }
    }

    private function conversionFailed(): ValidationException
    {
        return ValidationException::withMessages([
            'document' => 'The HEIC document could not be converted. Please upload a JPEG, PNG, or PDF instead.',
        ]);
    }
}
