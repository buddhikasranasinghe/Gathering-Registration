<?php

declare(strict_types=1);

namespace App\Foundation\IO\Http\Rules;

use App\Foundation\Uploads\UploadPurpose;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Storage;

/**
 * Ensures the submitted key points at a file that was uploaded directly to the
 * storage disk through a presigned URL for the expected purpose.
 */
final class DirectUploadKey implements ValidationRule
{
    public function __construct(
        private readonly UploadPurpose $purpose,
        private readonly ?string $scope = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match($this->pattern(), $value) !== 1) {
            $fail("The {$this->purpose->label()} could not be found. Please choose the file again.");

            return;
        }

        $disk = Storage::disk();

        if (! $disk->exists($value)) {
            $fail("The {$this->purpose->label()} could not be found. Please choose the file again.");

            return;
        }

        if ($disk->size($value) > $this->purpose->maxBytes()) {
            $fail("The {$this->purpose->label()} must be 5 MB or smaller.");
        }
    }

    private function pattern(): string
    {
        return '/^'.preg_quote($this->purpose->incomingDirectory($this->scope), '/')
            .'\/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'
            .'\.('.implode('|', $this->purpose->extensions()).')$/i';
    }
}
