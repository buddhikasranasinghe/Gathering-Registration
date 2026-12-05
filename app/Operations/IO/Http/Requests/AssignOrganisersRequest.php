<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignOrganisersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->activeCanManageOperations() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'organiser_ids' => ['array'],
            'organiser_ids.*' => ['integer', Rule::exists('users', 'id')],
        ];
    }
}
