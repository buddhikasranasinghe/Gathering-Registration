<?php

declare(strict_types=1);

namespace App\Identity\IO\Http\Requests;

use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SwitchDutyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return false;
        }

        $value = $this->string('duty')->toString();

        if ($value === Duty::DEFAULT_VALUE) {
            return true;
        }

        $duty = Duty::tryFrom($value);

        return $duty !== null && in_array($duty, $user->availableDuties(), true);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'duty' => ['required', 'string', Rule::in([Duty::DEFAULT_VALUE, ...Duty::values()])],
        ];
    }
}
