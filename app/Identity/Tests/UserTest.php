<?php

declare(strict_types=1);

namespace App\Identity\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Participation\Entities\Batch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class UserTest extends TestCase
{
    #[DataProvider('roles')]
    #[Test]
    public function when_a_person_is_created_with_a_role_then_they_hold_that_role(UserRole $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->assertRoleAssigned($user, $role);
    }

    #[Test]
    public function when_a_user_holds_a_batch_treasury_then_they_are_batch_scoped(): void
    {
        $user = User::factory()->admin()->create();

        $this->assertTrue($user->isBatchTreasurer());
        $this->assertTrue($user->isBatchScoped());
    }

    #[Test]
    public function when_a_batch_treasurer_has_no_batch_then_they_are_still_batch_scoped(): void
    {
        $user = User::factory()->create(['role' => UserRole::Admin]);

        $this->assertFalse($user->isBatchTreasurer());
        $this->assertTrue($user->isBatchScoped());
    }

    #[Test]
    public function when_a_user_holds_the_main_treasury_then_they_are_not_batch_scoped(): void
    {
        $user = User::factory()->mainTreasurer()->create();

        $this->assertFalse($user->isBatchTreasurer());
        $this->assertFalse($user->isBatchScoped());
    }

    #[Test]
    public function display_name_includes_nickname_when_present(): void
    {
        $user = User::factory()->make(['name' => 'Asheni Gangadari', 'nickname' => 'Petali']);

        $this->assertSame('Asheni Gangadari (Petali)', $user->displayName());
    }

    #[Test]
    public function display_name_omits_blank_or_duplicate_nickname(): void
    {
        $blank = User::factory()->make(['name' => 'Asheni Gangadari', 'nickname' => '  ']);
        $duplicate = User::factory()->make(['name' => 'Asheni Gangadari', 'nickname' => 'Asheni Gangadari']);
        $none = User::factory()->make(['name' => 'Asheni Gangadari', 'nickname' => null]);

        $this->assertSame('Asheni Gangadari', $blank->displayName());
        $this->assertSame('Asheni Gangadari', $duplicate->displayName());
        $this->assertSame('Asheni Gangadari', $none->displayName());
    }

    #[Test]
    public function when_a_user_holds_both_treasurer_roles_then_the_main_treasurer_wins(): void
    {
        $batch = Batch::factory()->create(['name' => 'Batch 37']);
        $user = User::factory()->create(['batch_id' => $batch->id]);

        $user->assignRoles([UserRole::MainTreasurer, UserRole::Admin]);
        $user->refresh();

        $this->assertSame(UserRole::MainTreasurer, $user->role);
        $this->assertSame(
            [UserRole::MainTreasurer, UserRole::Admin],
            $user->roleSet(),
        );
        $this->assertTrue($user->isMainTreasurer());
        $this->assertTrue($user->isBatchTreasurer());
        $this->assertFalse($user->isBatchScoped());
        $this->assertSame('Main Treasurer + Treasurer — Batch 37', $user->displayRoleLabel());
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function roles(): array
    {
        return collect(UserRole::cases())
            ->mapWithKeys(fn (UserRole $role): array => [$role->value => [$role]])
            ->all();
    }

    private function assertRoleAssigned(User $user, UserRole $role): void
    {
        $this->assertSame($role, $user->role);
        $this->assertSame([$role->value], $user->roles->pluck('name')->all());
    }
}
