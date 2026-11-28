<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Requests;

use App\Operations\Entities\ExpenseKind;
use App\Participation\Entities\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreActivityExpenseRequest extends FormRequest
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
            'amount' => ['required', 'numeric', 'min:0.01'],
            'kind' => ['required', new Enum(ExpenseKind::class)],
            'paid_at' => ['required', 'date'],
            'method' => ['required', new Enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:2000'],
            'documents' => ['nullable', 'array', 'max:10'],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png,heic,heif', 'max:10240'],
        ];
    }
}
