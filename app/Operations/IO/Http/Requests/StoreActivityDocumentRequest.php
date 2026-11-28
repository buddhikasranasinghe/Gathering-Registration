<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreActivityDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $activity = $this->route('activity');

        return $activity !== null && ($this->user()?->canWorkOnActivity($activity) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'expense_id' => [
                'nullable',
                'integer',
                Rule::exists('activity_expenses', 'id')->where('activity_id', $this->route('activity')?->getKey()),
            ],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,heic,heif', 'max:10240'],
        ];
    }
}
