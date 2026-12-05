<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Requests;

use App\Foundation\IO\Http\Rules\DirectUploadKey;
use App\Foundation\Uploads\UploadPurpose;
use App\Operations\Entities\Activity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreActivityDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $activity = $this->route('activity');

        return $activity !== null && ($this->user()?->activeCanWorkOnActivity($activity) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $activity = $this->route('activity');

        return [
            'expense_id' => [
                'nullable',
                'integer',
                Rule::exists('activity_expenses', 'id')->where('activity_id', $activity?->getKey()),
            ],
            'file_key' => [
                'required',
                'string',
                new DirectUploadKey(
                    UploadPurpose::ActivityDocument,
                    $activity instanceof Activity ? (string) $activity->getKey() : null,
                ),
            ],
            'file_name' => ['required', 'string', 'max:255'],
        ];
    }
}
