<?php

declare(strict_types=1);

namespace App\Identity\UseCases;

use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Identity\Exceptions\UserRoleChangeNotAllowedException;
use App\Identity\UseCases\Requests\UpdateUserRoleRequest;
use Illuminate\Support\Facades\DB;

final class UpdateUserRoleUseCase
{
    /**
     * @throws UserRoleChangeNotAllowedException
     */
    public function handle(UpdateUserRoleRequest $request): void
    {
        DB::transaction(function () use ($request): void {
            $requestedBy = $request->requestedBy->newQuery()->lockForUpdate()->findOrFail($request->requestedBy->getKey());
            $user = $request->user->newQuery()->lockForUpdate()->findOrFail($request->user->getKey());

            if (! $requestedBy->isSuperAdmin()) {
                throw new UserRoleChangeNotAllowedException('Only the Super Admin can change user roles.');
            }

            if ($requestedBy->is($user)) {
                throw new UserRoleChangeNotAllowedException('You cannot change your own role.');
            }

            $roles = $request->roles;

            if ($roles === []) {
                throw new UserRoleChangeNotAllowedException('Choose at least one role.');
            }

            if (in_array(UserRole::SuperAdmin, $roles, true) && count($roles) > 1) {
                throw new UserRoleChangeNotAllowedException('Super Admin cannot be combined with another role.');
            }

            if (in_array(UserRole::User, $roles, true) && count($roles) > 1) {
                throw new UserRoleChangeNotAllowedException('User cannot be combined with another role.');
            }

            if (in_array(UserRole::Admin, $roles, true) && $user->batch_id === null) {
                throw new UserRoleChangeNotAllowedException('A user without a batch cannot be promoted to Treasurer. Update the participant spreadsheet first.');
            }

            if ($user->isSuperAdmin()
                && ! in_array(UserRole::SuperAdmin, $roles, true)
                && User::query()
                    ->whereHas('roles', fn ($roles) => $roles->where('name', UserRole::SuperAdmin->value))
                    ->count() <= 1
            ) {
                throw new UserRoleChangeNotAllowedException('At least one Super Admin must remain.');
            }

            $user->assignRoles($roles);
        });
    }
}
