<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Requests;

use App\Foundation\IO\Http\Rules\DirectUploadKey;
use App\Foundation\Uploads\UploadPurpose;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ExpenseKind;
use App\Participation\Entities\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreActivityExpenseRequest extends FormRequest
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
            'amount' => ['required', 'numeric', 'min:0.01'],
            'kind' => ['required', new Enum(ExpenseKind::class)],
            'paid_at' => ['required', 'date'],
            'method' => ['required', new Enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:2000'],
            'document_keys' => ['nullable', 'array', 'max:10'],
            'document_keys.*' => [
                'required',
                'string',
                new DirectUploadKey(
                    UploadPurpose::ActivityDocument,
                    $activity instanceof Activity ? (string) $activity->getKey() : null,
                ),
            ],
            'document_names' => ['nullable', 'array', 'max:10'],
            'document_names.*' => ['nullable', 'string', 'max:255'],
        ];
    }
}
