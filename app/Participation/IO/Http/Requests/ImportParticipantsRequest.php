<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Requests;

use App\Foundation\IO\Http\Rules\DirectUploadKey;
use App\Foundation\Uploads\UploadPurpose;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ImportParticipantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file_key' => [
                'required',
                'string',
                new DirectUploadKey(UploadPurpose::ParticipantSpreadsheet),
            ],
            'file_name' => ['required', 'string', 'max:255'],
        ];
    }
}
