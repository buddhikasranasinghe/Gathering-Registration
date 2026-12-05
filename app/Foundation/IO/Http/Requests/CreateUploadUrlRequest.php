<?php

declare(strict_types=1);

namespace App\Foundation\IO\Http\Requests;

use App\Foundation\Uploads\UploadPurpose;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

abstract class CreateUploadUrlRequest extends FormRequest
{
    abstract public function uploadPurpose(): UploadPurpose;

    public function uploadScope(): ?string
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $purpose = $this->uploadPurpose();

        return [
            'filename' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail) use ($purpose): void {
                    $extension = strtolower(pathinfo((string) $value, PATHINFO_EXTENSION));

                    if (! in_array($extension, $purpose->extensions(), true)) {
                        $fail("The {$purpose->label()} must be a ".implode(', ', $purpose->extensions()).' file.');
                    }
                },
            ],
            'size' => ['required', 'integer', 'min:1', 'max:'.$purpose->maxBytes()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'size.max' => "The {$this->uploadPurpose()->label()} must be 5 MB or smaller.",
        ];
    }
}
