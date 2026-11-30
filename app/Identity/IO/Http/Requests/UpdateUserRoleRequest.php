<?php

declare(strict_types=1);

namespace App\Identity\IO\Http\Requests;

use App\Identity\Entities\UserRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'permission' => [
                'required',
                Rule::in([
                    UserRole::User->value,
                    UserRole::SuperAdmin->value,
                ]),
            ],
            'treasurer_roles' => ['array'],
            'treasurer_roles.*' => [
                'string',
                'distinct',
                Rule::in([
                    UserRole::MainTreasurer->value,
                    UserRole::Admin->value,
                ]),
            ],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('permission') !== UserRole::SuperAdmin->value) {
                    return;
                }

                if ($this->input('treasurer_roles', []) !== []) {
                    $validator->errors()->add('treasurer_roles', 'Super Admin cannot also be a treasurer.');
                }
            },
        ];
    }
}
