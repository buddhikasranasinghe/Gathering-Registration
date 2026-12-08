<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->activeCanManageOperations() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Str::squish((string) $this->input('name')),
            'vendor_id' => $this->input('vendor_id') === 'new' ? null : $this->input('vendor_id'),
            'vendor.name' => Str::squish((string) $this->input('vendor.name')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'scheduled_at' => ['nullable', 'date_format:Y-m-d'],
            'budget_amount' => ['required', 'numeric', 'min:0'],
            'agreed_amount' => ['nullable', 'numeric', 'min:0'],
            'vendor_id' => ['nullable', 'integer', Rule::exists('vendors', 'id')],
            'vendor.name' => ['nullable', 'string', 'max:255', 'required_with:vendor.contact_name,vendor.phone,vendor.notes'],
            'vendor.contact_name' => ['nullable', 'string', 'max:255'],
            'vendor.phone' => ['nullable', 'string', 'max:30'],
            'vendor.notes' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'organiser_ids' => ['nullable', 'array'],
            'organiser_ids.*' => ['integer', Rule::exists('users', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'vendor.name.required_with' => 'Enter a vendor name, or clear the extra vendor details.',
        ];
    }
}
