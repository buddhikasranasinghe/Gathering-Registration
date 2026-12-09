<?php

declare(strict_types=1);

namespace App\Allocations\IO\Http\Requests;

use App\Allocations\Entities\AllocationType;
use App\Identity\Entities\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateAllocationTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->activeCanAccessAllocations();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Str::squish((string) $this->input('name')),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var AllocationType $allocationType */
        $allocationType = $this->route('allocationType');

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('allocation_types', 'name')->ignore($allocationType)],
            'per_attendee_quantity' => ['required', 'integer', 'min:1', 'max:65535'],
        ];
    }
}
