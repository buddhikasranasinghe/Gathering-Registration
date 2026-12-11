<?php

declare(strict_types=1);

namespace App\Identity\UseCases;

use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Identity\IO\Mail\UserAccountCreatedMail;
use App\Identity\UseCases\Requests\CreateUserRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

final class CreateUserUseCase
{
    public function handle(CreateUserRequest $request): User
    {
        $user = DB::transaction(function () use ($request): User {
            if (User::query()->where('email', $request->email)->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'An account already exists for this email address.',
                ]);
            }

            if (in_array(UserRole::User, $request->roles, true) && count($request->roles) > 1) {
                throw ValidationException::withMessages([
                    'permission' => 'User cannot be combined with another role.',
                ]);
            }

            if (in_array(UserRole::Admin, $request->roles, true) && $request->batchId === null) {
                throw ValidationException::withMessages([
                    'batch_id' => 'A Treasurer needs a batch.',
                ]);
            }

            $user = User::query()->create([
                'name' => $request->name,
                'nickname' => $request->nickname,
                'email' => $request->email,
                'role' => UserRole::primaryFor($request->roles),
                'batch_id' => $request->batchId,
            ]);

            $user->assignRoles($request->roles);

            return $user;
        });

        Mail::to($user->email)->send(
            new UserAccountCreatedMail($user, $this->dutiesFor($user)),
        );

        return $user;
    }

    /**
     * The duty labels shown in the welcome email.
     *
     * @return array<int, string>
     */
    private function dutiesFor(User $user): array
    {
        return array_map(
            static fn (UserRole $role): string => $role === UserRole::Admin && $user->batch !== null
                ? $role->label().' — '.$user->batch->name
                : $role->label(),
            $user->roleSet(),
        );
    }
}
