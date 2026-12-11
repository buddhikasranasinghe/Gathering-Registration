<?php

declare(strict_types=1);

namespace App\Identity\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Identity\IO\Mail\UserAccountCreatedMail;
use App\Participation\Entities\Batch;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class CreateUserTest extends TestCase
{
    #[Test]
    public function when_a_super_admin_creates_a_user_then_the_account_and_welcome_email_are_created(): void
    {
        Mail::fake();

        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->post(route('users.store'), [
            'name' => 'Nimal Perera',
            'nickname' => 'Nimal',
            'email' => 'Nimal@Example.com ',
            'permission' => UserRole::User->value,
        ]);

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('status', 'User account created for Nimal Perera. A welcome email was sent to nimal@example.com.');

        $user = User::query()->where('email', 'nimal@example.com')->firstOrFail();
        $this->assertSame('Nimal Perera', $user->name);
        $this->assertSame('Nimal', $user->nickname);
        $this->assertSame(UserRole::User, $user->role);
        $this->assertNull($user->batch_id);
        $this->assertSame([UserRole::User->value], $user->roles()->pluck('name')->all());

        Mail::assertSent(
            UserAccountCreatedMail::class,
            fn (UserAccountCreatedMail $mail): bool => $mail->user->is($user)
                && $mail->duties === ['User']
                && $mail->hasTo('nimal@example.com'),
        );
    }

    #[Test]
    public function when_a_treasurer_is_created_with_a_batch_then_the_batch_and_duties_are_saved(): void
    {
        Mail::fake();

        $superAdmin = User::factory()->superAdmin()->create();
        $batch = Batch::factory()->create(['name' => '40']);

        $this->actingAs($superAdmin)->post(route('users.store'), [
            'name' => 'Kamal Silva',
            'email' => 'kamal@example.com',
            'batch_id' => $batch->id,
            'permission' => UserRole::User->value,
            'treasurer_roles' => [UserRole::Admin->value, UserRole::Counter->value],
        ])->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'kamal@example.com')->firstOrFail();
        $this->assertSame($batch->id, $user->batch_id);
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertEqualsCanonicalizing(
            [UserRole::Admin->value, UserRole::Counter->value],
            $user->roles()->pluck('name')->all(),
        );

        Mail::assertSent(
            UserAccountCreatedMail::class,
            fn (UserAccountCreatedMail $mail): bool => $mail->user->is($user)
                && $mail->duties === ['Treasurer — 40', 'Counter'],
        );
    }

    #[Test]
    public function when_a_super_admin_is_created_with_duties_then_all_roles_are_saved(): void
    {
        Mail::fake();

        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)->post(route('users.store'), [
            'name' => 'Ruwan Fernando',
            'email' => 'ruwan@example.com',
            'permission' => UserRole::SuperAdmin->value,
            'treasurer_roles' => [UserRole::MainTreasurer->value],
        ])->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'ruwan@example.com')->firstOrFail();
        $this->assertSame(UserRole::SuperAdmin, $user->role);
        $this->assertEqualsCanonicalizing(
            [UserRole::SuperAdmin->value, UserRole::MainTreasurer->value],
            $user->roles()->pluck('name')->all(),
        );

        Mail::assertSent(
            UserAccountCreatedMail::class,
            fn (UserAccountCreatedMail $mail): bool => $mail->user->is($user)
                && $mail->duties === ['Super Admin', 'Main Treasurer'],
        );
    }

    #[Test]
    public function when_a_treasurer_is_created_without_a_batch_then_validation_fails_and_no_email_is_sent(): void
    {
        Mail::fake();

        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->post(route('users.store'), [
            'name' => 'No Batch Treasurer',
            'email' => 'no-batch@example.com',
            'permission' => UserRole::User->value,
            'treasurer_roles' => [UserRole::Admin->value],
        ]);

        $response->assertSessionHasErrors([
            'batch_id' => 'Treasurer role needs a batch.',
        ]);
        $this->assertDatabaseMissing('users', ['email' => 'no-batch@example.com']);
        Mail::assertNothingSent();
    }

    #[Test]
    public function when_the_email_already_exists_then_validation_fails_and_no_email_is_sent(): void
    {
        Mail::fake();

        $superAdmin = User::factory()->superAdmin()->create();
        User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->actingAs($superAdmin)->post(route('users.store'), [
            'name' => 'Duplicate Email',
            'email' => 'taken@example.com',
            'permission' => UserRole::User->value,
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 2);
        Mail::assertNothingSent();
    }

    #[DataProvider('nonSuperAdminRoles')]
    #[Test]
    public function when_a_non_super_admin_creates_a_user_then_the_request_is_forbidden(UserRole $role): void
    {
        Mail::fake();

        $actor = match ($role) {
            UserRole::Admin => User::factory()->admin()->create(),
            UserRole::MainTreasurer => User::factory()->mainTreasurer()->create(),
            default => User::factory()->create(),
        };

        $this->actingAs($actor)->post(route('users.store'), [
            'name' => 'Not Allowed',
            'email' => 'not-allowed@example.com',
            'permission' => UserRole::User->value,
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'not-allowed@example.com']);
        Mail::assertNothingSent();
    }

    #[Test]
    public function when_a_guest_creates_a_user_then_the_request_redirects_to_login(): void
    {
        Mail::fake();

        $this->post(route('users.store'), [
            'name' => 'Guest User',
            'email' => 'guest@example.com',
            'permission' => UserRole::User->value,
        ])->assertRedirect(route('login'));

        $this->assertDatabaseMissing('users', ['email' => 'guest@example.com']);
        Mail::assertNothingSent();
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
}
