<?php

declare(strict_types=1);

use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $guard = config('auth.defaults.guard');
        $now = now();

        foreach (UserRole::cases() as $role) {
            DB::table('roles')->insertOrIgnore([
                'name' => $role->value,
                'guard_name' => $guard,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $roleIds = DB::table('roles')
            ->where('guard_name', $guard)
            ->pluck('id', 'name');

        $modelType = (new User)->getMorphClass();

        DB::table('users')
            ->select(['id', 'role'])
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($modelType, $roleIds): void {
                foreach ($users as $user) {
                    $roleName = $user->role;

                    if ($roleName === null || ! isset($roleIds[$roleName])) {
                        continue;
                    }

                    $alreadyAssigned = DB::table('model_has_roles')
                        ->where('role_id', $roleIds[$roleName])
                        ->where('model_type', $modelType)
                        ->where('model_id', $user->id)
                        ->exists();

                    if ($alreadyAssigned) {
                        continue;
                    }

                    DB::table('model_has_roles')->insert([
                        'role_id' => $roleIds[$roleName],
                        'model_type' => $modelType,
                        'model_id' => $user->id,
                    ]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Role assignments are data. Leave them in place when rolling back.
    }
};
