<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Requests;

use App\Operations\Entities\ExpenseKind;
use App\Participation\Entities\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class UpdateActivityExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $activity = $this->route('activity');
        $expense = $this->route('expense');

        return $activity !== null
            && $expense !== null
            && $expense->activity_id === $activity->getKey()
            && ($this->user()?->activeCanWorkOnActivity($activity) ?? false);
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
        ];
    }
}
