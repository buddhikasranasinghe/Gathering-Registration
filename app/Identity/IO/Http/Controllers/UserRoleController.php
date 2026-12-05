<?php

declare(strict_types=1);

namespace App\Identity\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Identity\Exceptions\UserRoleChangeNotAllowedException;
use App\Identity\IO\Http\Requests\UpdateUserRoleRequest;
use App\Identity\UseCases\Requests\UpdateUserRoleRequest as UpdateUserRole;
use App\Identity\UseCases\UpdateUserRoleUseCase;
use Illuminate\Http\RedirectResponse;

class UserRoleController extends Controller
{
    public function update(
        UpdateUserRoleRequest $request,
        User $user,
        UpdateUserRoleUseCase $updateUserRole,
    ): RedirectResponse {
        $roles = $this->rolesFrom($request);

        try {
            $updateUserRole->handle(new UpdateUserRole(
                requestedBy: $request->user(),
                user: $user,
                roles: $roles,
            ));
        } catch (UserRoleChangeNotAllowedException $exception) {
            return back()->withErrors(['permission' => $exception->getMessage()]);
        }

        return back()->with('status', $user->name.' is now '.$this->roleSummary($roles).'.');
    }

    /**
     * @return array<int, UserRole>
     */
    private function rolesFrom(UpdateUserRoleRequest $request): array
    {
        $roles = array_map(
            static fn (string $value): UserRole => UserRole::from($value),
            $request->input('treasurer_roles', []),
        );

        if ($request->string('permission')->toString() === UserRole::SuperAdmin->value) {
            return [UserRole::SuperAdmin, ...$roles];
        }

        return $roles === [] ? [UserRole::User] : $roles;
    }

    /**
     * @param  array<int, UserRole>  $roles
     */
    private function roleSummary(array $roles): string
    {
        usort($roles, static fn (UserRole $left, UserRole $right): int => $left->order() <=> $right->order());

        return implode(' and ', array_map(
            static fn (UserRole $role): string => $role->label(),
            $roles,
        ));
    }
}
