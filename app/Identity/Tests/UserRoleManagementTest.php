<?php

declare(strict_types=1);

namespace App\Identity\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Participation\Entities\Batch;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;

final class UserRoleManagementTest extends TestCase
{
    #[DataProvider('roleTransitions')]
    #[Test]
    public function when_a_super_admin_changes_a_user_role_then_the_new_roles_are_saved_and_synced(
        UserRole $currentRole,
        array $newRoles,
        string $expectedSummary,
    ): void {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->for(Batch::factory())->create(['role' => $currentRole]);

        $response = $this->actingAs($superAdmin)->patch(
            route('users.role.update', $user),
            $this->payloadFor($newRoles),
        );

        $this->assertRolesWereUpdated($response, $user, $newRoles, $expectedSummary);
    }

    #[Test]
    public function when_a_super_admin_gives_a_user_both_treasurer_roles_then_both_roles_are_kept(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->for(Batch::factory())->create();

        $response = $this->actingAs($superAdmin)->patch(
            route('users.role.update', $user),
            $this->payloadFor([UserRole::MainTreasurer, UserRole::Admin]),
        );

        $this->assertRolesWereUpdated(
            $response,
            $user,
            [UserRole::MainTreasurer, UserRole::Admin],
            'Main Treasurer and Treasurer',
        );
        $this->assertTrue($user->isMainTreasurer());
        $this->assertTrue($user->isBatchTreasurer());
        $this->assertFalse($user->isBatchScoped());
    }

    #[Test]
    public function when_a_super_admin_combines_super_admin_with_a_treasurer_role_then_both_are_saved(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->for(Batch::factory())->create();

        $response = $this->actingAs($superAdmin)->patch(
            route('users.role.update', $user),
            [
                'permission' => UserRole::SuperAdmin->value,
                'treasurer_roles' => [UserRole::MainTreasurer->value],
            ],
        );

        $this->assertRolesWereUpdated(
            $response,
            $user,
            [UserRole::SuperAdmin, UserRole::MainTreasurer],
            'Super Admin and Main Treasurer',
        );
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->isMainTreasurer());
    }

    #[Test]
    public function when_a_super_admin_promotes_a_user_without_a_batch_then_the_change_is_rejected(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($superAdmin)->patch(
            route('users.role.update', $user),
            $this->payloadFor([UserRole::Admin]),
        );

        $response->assertSessionHasErrors([
            'permission' => 'A user without a batch cannot be promoted to Treasurer. Update the participant spreadsheet first.',
        ]);
        $this->assertSame(UserRole::User, $user->refresh()->role);
    }

    #[Test]
    public function when_a_super_admin_promotes_a_user_without_a_batch_to_main_treasurer_then_the_change_is_saved(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($superAdmin)->patch(
            route('users.role.update', $user),
            $this->payloadFor([UserRole::MainTreasurer]),
        );

        $this->assertRolesWereUpdated($response, $user, [UserRole::MainTreasurer], 'Main Treasurer');
    }

    #[Test]
    public function when_a_super_admin_promotes_a_user_without_a_batch_to_super_admin_then_the_super_admin_role_is_saved(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($superAdmin)->patch(
            route('users.role.update', $user),
            $this->payloadFor([UserRole::SuperAdmin]),
        );

        $this->assertRolesWereUpdated($response, $user, [UserRole::SuperAdmin], 'Super Admin');
    }

    #[Test]
    public function when_the_counter_role_row_is_missing_then_assigning_it_still_works(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->for(Batch::factory())->create();

        Role::query()->where('name', UserRole::Counter->value)->delete();

        $response = $this->actingAs($superAdmin)->patch(
            route('users.role.update', $user),
            $this->payloadFor([UserRole::Counter]),
        );

        $this->assertRolesWereUpdated($response, $user, [UserRole::Counter], 'Counter');
    }

    #[Test]
    public function when_a_super_admin_attempts_to_change_their_own_role_then_the_change_is_rejected(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->patch(
            route('users.role.update', $superAdmin),
            $this->payloadFor([UserRole::User]),
        );

        $this->assertOwnRoleWasNotChanged($response, $superAdmin);
    }

    #[DataProvider('nonSuperAdminRoles')]
    #[Test]
    public function when_a_non_super_admin_changes_a_user_role_then_the_request_is_forbidden(UserRole $role): void
    {
        $actor = match ($role) {
            UserRole::Admin => User::factory()->admin()->create(),
            UserRole::MainTreasurer => User::factory()->mainTreasurer()->create(),
            default => User::factory()->create(),
        };
        $user = User::factory()->create();

        $response = $this->actingAs($actor)->patch(
            route('users.role.update', $user),
            $this->payloadFor([UserRole::Admin]),
        );

        $this->assertRoleChangeWasForbidden($response, $user);
    }

    #[Test]
    public function when_a_guest_changes_a_user_role_then_the_request_redirects_to_login(): void
    {
        $user = User::factory()->create();

        $response = $this->patch(
            route('users.role.update', $user),
            $this->payloadFor([UserRole::Admin]),
        );

        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function when_a_super_admin_views_the_users_page_then_the_protected_and_editable_roles_are_shown(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Buddhika']);
        $batch = Batch::factory()->create(['name' => '40']);
        $user = User::factory()->admin()->create(['name' => 'Saman', 'batch_id' => $batch->id]);

        $response = $this->actingAs($superAdmin)->get(route('users.index'));

        $this->assertUsersPageIsShown($response, $user);
    }

    #[Test]
    public function when_a_role_filter_is_applied_then_only_matching_users_are_listed(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        User::factory()->create(['name' => 'Alice User']);
        User::factory()->admin()->create(['name' => 'Bob Admin']);

        $response = $this->actingAs($superAdmin)->get(route('users.index', ['role' => UserRole::Admin->value]));

        $response->assertOk();
        $response->assertViewHas(
            'users',
            fn ($users): bool => $users->total() === 1
                && $users->first()->name === 'Bob Admin',
        );
    }

    #[Test]
    public function when_a_user_holds_two_roles_then_a_filter_for_either_role_finds_them(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->for(Batch::factory())->create(['name' => 'Dual Role']);
        $user->assignRoles([UserRole::MainTreasurer, UserRole::Admin]);

        foreach ([UserRole::MainTreasurer, UserRole::Admin] as $role) {
            $response = $this->actingAs($superAdmin)->get(route('users.index', ['role' => $role->value]));

            $response->assertOk();
            $response->assertViewHas(
                'users',
                fn ($users): bool => $users->total() === 1
                    && $users->first()->name === 'Dual Role',
            );
        }
    }

    #[Test]
    public function when_a_batch_filter_is_applied_then_only_users_in_that_batch_are_listed(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $batch = Batch::factory()->create(['name' => 'Batch A']);
        User::factory()->admin()->create(['name' => 'Batch Member', 'batch_id' => $batch->id]);
        User::factory()->create(['name' => 'Other Member']);

        $response = $this->actingAs($superAdmin)->get(route('users.index', ['batch_id' => $batch->id]));

        $response->assertOk();
        $response->assertViewHas(
            'users',
            fn ($users): bool => $users->total() === 1
                && $users->first()->name === 'Batch Member',
        );
    }

    #[Test]
    public function when_combined_filters_are_applied_then_only_matching_users_are_listed(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $batch = Batch::factory()->create(['name' => 'Batch A']);
        User::factory()->admin()->create(['name' => 'Admin In Batch', 'batch_id' => $batch->id]);
        User::factory()->admin()->create(['name' => 'Admin Elsewhere']);
        User::factory()->create(['name' => 'User In Batch', 'batch_id' => $batch->id]);

        $response = $this->actingAs($superAdmin)->get(route('users.index', [
            'role' => UserRole::Admin->value,
            'batch_id' => $batch->id,
            'search' => 'Admin',
        ]));

        $response->assertOk();
        $response->assertViewHas(
            'users',
            fn ($users): bool => $users->total() === 1
                && $users->first()->name === 'Admin In Batch',
        );
    }

    #[Test]
    public function when_an_invalid_role_filter_is_applied_then_all_users_are_listed(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        User::factory()->create(['name' => 'Alice User']);
        User::factory()->create(['name' => 'Bob User']);

        $response = $this->actingAs($superAdmin)->get(route('users.index', ['role' => 'not-a-role']));

        $response->assertOk();
        $response->assertViewHas(
            'users',
            fn ($users): bool => $users->total() === 3,
        );
    }

    #[Test]
    public function when_the_users_search_is_applied_then_only_matching_users_are_listed(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        User::factory()->create(['name' => 'Alice Perera']);
        User::factory()->create(['name' => 'Bob Silva']);

        $response = $this->actingAs($superAdmin)->get(route('users.index', ['search' => 'Alice']));

        $this->assertUsersPageIsFiltered($response);
    }

    #[DataProvider('nonSuperAdminRoles')]
    #[Test]
    public function when_a_non_super_admin_views_the_users_page_then_the_request_is_forbidden(UserRole $role): void
    {
        $user = match ($role) {
            UserRole::Admin => User::factory()->admin()->create(),
            UserRole::MainTreasurer => User::factory()->mainTreasurer()->create(),
            default => User::factory()->create(),
        };

        $response = $this->actingAs($user)->get(route('users.index'));

        $response->assertForbidden();
    }

    /**
     * @return array<string, array{UserRole, array<int, UserRole>, string}>
     */
    public static function roleTransitions(): array
    {
        return [
            'promote a user' => [UserRole::User, [UserRole::Admin], 'Treasurer'],
            'demote a treasurer' => [UserRole::Admin, [UserRole::User], 'User'],
            'promote a user to main treasurer' => [UserRole::User, [UserRole::MainTreasurer], 'Main Treasurer'],
            'promote a user to counter' => [UserRole::User, [UserRole::Counter], 'Counter'],
            'promote a treasurer to main treasurer' => [UserRole::Admin, [UserRole::MainTreasurer], 'Main Treasurer'],
            'demote a main treasurer to treasurer' => [UserRole::MainTreasurer, [UserRole::Admin], 'Treasurer'],
            'promote a user to super admin' => [UserRole::User, [UserRole::SuperAdmin], 'Super Admin'],
            'promote a treasurer to super admin' => [UserRole::Admin, [UserRole::SuperAdmin], 'Super Admin'],
            'demote a super admin to a user' => [UserRole::SuperAdmin, [UserRole::User], 'User'],
            'demote a super admin to a main treasurer' => [UserRole::SuperAdmin, [UserRole::MainTreasurer], 'Main Treasurer'],
            'demote a super admin to a treasurer' => [UserRole::SuperAdmin, [UserRole::Admin], 'Treasurer'],
            'give a user both treasurer roles' => [UserRole::User, [UserRole::MainTreasurer, UserRole::Admin], 'Main Treasurer and Treasurer'],
            'keep both roles when moving to the main treasurer' => [UserRole::MainTreasurer, [UserRole::MainTreasurer, UserRole::Admin], 'Main Treasurer and Treasurer'],
            'drop the batch treasurer role' => [UserRole::MainTreasurer, [UserRole::MainTreasurer], 'Main Treasurer'],
        ];
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function nonSuperAdminRoles(): array
    {
        return [
            'admin' => [UserRole::Admin],
            'main_treasurer' => [UserRole::MainTreasurer],
            'user' => [UserRole::User],
        ];
    }

    /**
     * @param  array<int, UserRole>  $roles
     * @return array<string, mixed>
     */
    private function payloadFor(array $roles): array
    {
        if (in_array(UserRole::SuperAdmin, $roles, true)) {
            return ['permission' => UserRole::SuperAdmin->value];
        }

        return [
            'permission' => UserRole::User->value,
            'treasurer_roles' => array_values(array_map(
                static fn (UserRole $role): string => $role->value,
                array_filter($roles, static fn (UserRole $role): bool => $role !== UserRole::User),
            )),
        ];
    }

    /**
     * @param  array<int, UserRole>  $roles
     */
    private function assertRolesWereUpdated(TestResponse $response, User $user, array $roles, string $expectedSummary): void
    {
        $response->assertRedirect();
        $response->assertSessionHas('status', $user->name.' is now '.$expectedSummary.'.');
        $user->refresh();

        $this->assertSame(UserRole::primaryFor($roles), $user->role);
        $this->assertEqualsCanonicalizing(
            array_map(static fn (UserRole $role): string => $role->value, $roles),
            $user->roles()->pluck('name')->all(),
        );
    }

    private function assertOwnRoleWasNotChanged(TestResponse $response, User $superAdmin): void
    {
        $response->assertSessionHasErrors(['permission' => 'You cannot change your own role.']);
        $superAdmin->refresh();

        $this->assertSame(UserRole::SuperAdmin, $superAdmin->role);
        $this->assertSame([UserRole::SuperAdmin->value], $superAdmin->roles()->pluck('name')->all());
    }

    private function assertRoleChangeWasForbidden(TestResponse $response, User $user): void
    {
        $response->assertForbidden();
        $user->refresh();

        $this->assertSame(UserRole::User, $user->role);
    }

    private function assertUsersPageIsShown(TestResponse $response, User $user): void
    {
        $response->assertOk();
        $response->assertSee($user->name);
        $response->assertSee('Protected');
        $response->assertSee('title="You cannot change your own role."', false);
        $response->assertSee('Treasurer — 40');
        $response->assertSeeInOrder([
            'data-role-picker',
            'name="permission"',
            'value="'.UserRole::User->value.'"',
            'value="'.UserRole::SuperAdmin->value.'"',
            'name="treasurer_roles[]"',
            'value="'.UserRole::MainTreasurer->value.'"',
            'value="'.UserRole::Admin->value.'"',
            'value="'.UserRole::Counter->value.'"',
            'Save roles',
        ], false);
    }

    private function assertUsersPageIsFiltered(TestResponse $response): void
    {
        $response->assertOk();
        $response->assertViewHas(
            'users',
            fn ($users): bool => $users->total() === 1
                && $users->first()->name === 'Alice Perera',
        );
    }
}
