<?php

declare(strict_types=1);

namespace App\Identity\Tests;

use App\Audit\Entities\AuditLog;
use App\Audit\Presenters\AuditEntryPresenter;
use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Identity\Exceptions\ImpersonationNotAllowedException;
use App\Identity\Services\ImpersonationManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ImpersonationTest extends TestCase
{
    #[Test]
    public function when_a_super_admin_impersonates_a_user_then_the_session_switches_to_that_user(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Buddhika']);
        $user = User::factory()->create(['name' => 'Saman']);

        $response = $this->actingAs($superAdmin)->post(route('users.impersonate', $user));

        $response->assertRedirect(route('home'));
        $response->assertSessionHas('status', 'You are now impersonating Saman.');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(app(ImpersonationManager::class)->isActive());
        $this->assertTrue(app(ImpersonationManager::class)->impersonator()->is($superAdmin));
    }

    #[Test]
    public function when_a_guest_impersonates_then_the_request_redirects_to_login(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('users.impersonate', $user));

        $response->assertRedirect(route('login'));
    }

    #[DataProvider('nonSuperAdminRoles')]
    #[Test]
    public function when_a_non_super_admin_impersonates_then_the_request_is_forbidden(UserRole $role): void
    {
        $actor = match ($role) {
            UserRole::Admin => User::factory()->admin()->create(),
            UserRole::MainTreasurer => User::factory()->mainTreasurer()->create(),
            default => User::factory()->create(),
        };
        $user = User::factory()->create();

        $response = $this->actingAs($actor)->post(route('users.impersonate', $user));

        $response->assertForbidden();
        $this->assertAuthenticatedAs($actor);
    }

    #[Test]
    public function when_a_super_admin_impersonates_themselves_then_the_request_is_rejected(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->post(route('users.impersonate', $superAdmin));

        $response->assertSessionHasErrors(['impersonation' => 'You cannot impersonate yourself.']);
        $this->assertAuthenticatedAs($superAdmin);
    }

    #[Test]
    public function when_a_super_admin_impersonates_another_super_admin_then_the_request_is_rejected(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $otherSuperAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->post(route('users.impersonate', $otherSuperAdmin));

        $response->assertSessionHasErrors(['impersonation' => 'You cannot impersonate another Super Admin.']);
        $this->assertAuthenticatedAs($superAdmin);
    }

    #[Test]
    public function when_a_super_admin_is_already_impersonating_then_starting_again_is_rejected(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $this->actingAs($superAdmin);
        session()->put(ImpersonationManager::ACTOR_ID_KEY, $superAdmin->getKey());
        session()->put(ImpersonationManager::ACTOR_NAME_KEY, $superAdmin->name);

        $this->expectException(ImpersonationNotAllowedException::class);
        $this->expectExceptionMessage('You are already impersonating a user.');

        app(ImpersonationManager::class)->start($superAdmin, $secondUser);
    }

    #[Test]
    public function when_the_impersonated_user_returns_then_the_super_admin_is_signed_back_in(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();

        $this->actingAs($superAdmin)->post(route('users.impersonate', $user));

        $response = $this->post(route('impersonation.stop'));

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('status', 'You have returned to your account.');
        $this->assertAuthenticatedAs($superAdmin);
        $this->assertFalse(app(ImpersonationManager::class)->isActive());
    }

    #[Test]
    public function when_nobody_is_impersonating_then_stopping_reports_an_error(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->post(route('impersonation.stop'));

        $response->assertRedirect(route('home'));
        $response->assertSessionHasErrors(['impersonation' => 'You are not impersonating anyone.']);
    }

    #[Test]
    public function when_the_original_super_admin_is_deleted_then_stopping_ends_the_session(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();

        $this->actingAs($superAdmin)->post(route('users.impersonate', $user));
        $superAdmin->delete();

        $response = $this->post(route('impersonation.stop'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[Test]
    public function when_the_original_super_admin_is_demoted_then_stopping_ends_the_session(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();

        $this->actingAs($superAdmin)->post(route('users.impersonate', $user));
        $superAdmin->forceFill(['role' => UserRole::User])->save();

        $response = $this->post(route('impersonation.stop'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[Test]
    public function when_a_user_is_impersonated_then_the_banner_is_shown_on_every_page(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->create(['name' => 'Saman']);

        $this->actingAs($superAdmin)->post(route('users.impersonate', $user));

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('You are impersonating');
        $response->assertSee('Saman');
        $response->assertSee('Return to my account');
    }

    #[Test]
    public function when_nobody_is_impersonated_then_the_banner_is_not_shown(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->get(route('home'));

        $response->assertOk();
        $response->assertDontSee('Return to my account');
    }

    #[Test]
    public function when_a_super_admin_views_the_users_page_then_impersonation_is_offered_for_regular_users_only(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();
        $otherSuperAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->get(route('users.index'));

        $response->assertOk();
        $response->assertSee('action="'.route('users.impersonate', $user).'"', false);
        $response->assertDontSee('action="'.route('users.impersonate', $superAdmin).'"', false);
        $response->assertDontSee('action="'.route('users.impersonate', $otherSuperAdmin).'"', false);
    }

    #[Test]
    public function when_an_impersonated_user_changes_a_record_then_the_audit_log_names_the_super_admin(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Buddhika']);
        $user = User::factory()->create(['name' => 'Saman']);

        $this->actingAs($superAdmin)->post(route('users.impersonate', $user));

        $user->update(['name' => 'Saman Perera']);

        $log = AuditLog::query()->latest('id')->firstOrFail();
        $entry = app(AuditEntryPresenter::class)->present($log);

        $this->assertSame('Saman', $log->actorName());
        $this->assertSame('Buddhika', $log->getProperty('impersonated_by_name'));
        $this->assertSame('Buddhika', $entry['context']['Impersonated by']);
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
