<?php

declare(strict_types=1);

namespace App\Identity\IO\Http\Requests;

use App\Identity\Entities\UserRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CreateUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    /**
     * Normalize the input before validation.
     */
    protected function prepareForValidation(): void
    {
        $nickname = Str::squish((string) $this->input('nickname'));

        $this->merge([
            'name' => Str::squish((string) $this->input('name')),
            'nickname' => $nickname === '' ? null : $nickname,
            'email' => Str::lower(trim((string) $this->input('email'))),
            'batch_id' => $this->filled('batch_id') ? $this->input('batch_id') : null,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'nickname' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'batch_id' => ['nullable', 'integer', Rule::exists('batches', 'id')],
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
                    UserRole::Counter->value,
                ]),
            ],
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $isTreasurer = in_array(
                UserRole::Admin->value,
                (array) $this->input('treasurer_roles', []),
                true,
            );

            if ($isTreasurer && ! $this->filled('batch_id')) {
                $validator->errors()->add('batch_id', 'Treasurer role needs a batch.');
            }
        });
    }

    /**
     * The roles selected in the form.
     *
     * @return array<int, UserRole>
     */
    public function roles(): array
    {
        $roles = array_map(
            static fn (string $value): UserRole => UserRole::from($value),
            $this->validated('treasurer_roles', []) ?? [],
        );

        if ($this->validated('permission') === UserRole::SuperAdmin->value) {
            return [UserRole::SuperAdmin, ...$roles];
        }

        return $roles === [] ? [UserRole::User] : $roles;
    }
}
