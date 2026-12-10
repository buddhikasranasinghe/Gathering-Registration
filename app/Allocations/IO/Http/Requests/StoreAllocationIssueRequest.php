<?php

declare(strict_types=1);

namespace App\Allocations\IO\Http\Requests;

use App\Allocations\Entities\AllocationType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAllocationIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->activeCanIssueAllocations() ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ticket_number' => ['required', 'string', 'max:50'],
            'allocation_type_id' => ['nullable', 'integer', Rule::exists(AllocationType::class, 'id')],
            'quantity' => ['nullable', 'integer', 'min:1', 'required_without:all'],
            'all' => ['nullable', 'boolean'],
        ];
    }
}
