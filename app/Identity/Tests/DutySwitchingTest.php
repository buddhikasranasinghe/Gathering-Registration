<?php

declare(strict_types=1);

namespace App\Identity\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Identity\IO\Mail\OneTimePasscodeMail;
use App\Operations\Entities\Activity;
use App\Participation\Entities\Batch;
use App\Participation\Entities\Participant;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;

final class DutySwitchingTest extends TestCase
{
    #[Test]
    public function login_starts_in_the_default_view(): void
    {
        Mail::fake();

        $user = User::factory()->mainTreasurer()->create();

        $this->post(route('login.store'), ['email' => $user->email]);

        $code = Mail::sent(OneTimePasscodeMail::class)->last()->code;

        $response = $this->post(route('verify.store'), ['code' => $code]);

        $response->assertRedirect(route('home'));
        $response->assertSessionHas('active_duty', Duty::DEFAULT_VALUE);
    }

    #[Test]
    public function a_missing_session_duty_falls_back_to_the_primary_duty(): void
    {
        $user = User::factory()->mainTreasurer()->create();

        $this->actingAs($user)
            ->get(route('treasury.index'))
            ->assertOk();
    }

    #[Test]
    public function an_unknown_session_duty_falls_back_to_the_primary_duty(): void
    {
        $user = User::factory()->mainTreasurer()->create();

        $this->actingAs($user)
            ->withSession(['active_duty' => 'not-a-duty'])
            ->get(route('treasury.index'))
            ->assertOk();
    }

    #[Test]
    public function the_default_view_keeps_the_account_areas_for_a_super_admin(): void
    {
        $user = User::factory()->superAdmin()->create();

        $this->actingAs($user)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('users.index'))
            ->assertOk();
    }

    #[Test]
    public function a_super_admin_acting_as_main_treasurer_cannot_open_admin_pages(): void
    {
        $user = User::factory()->superAdmin()->create();
        $user->assignRoles([UserRole::SuperAdmin, UserRole::MainTreasurer]);

        $this->actingAs($user)
            ->withSession(['active_duty' => Duty::MainTreasurer->value])
            ->get(route('users.index'))
            ->assertRedirect(route('home'));
    }

    #[Test]
    public function switching_to_main_treasurer_lands_on_the_treasury(): void
    {
        $user = User::factory()->mainTreasurer()->create();

        $response = $this->actingAs($user)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->post(route('duty.switch'), ['duty' => Duty::MainTreasurer->value]);

        $response->assertRedirect(route('treasury.index'));
        $response->assertSessionHas('active_duty', Duty::MainTreasurer->value);
    }

    #[Test]
    public function switching_to_batch_treasurer_lands_on_their_batch(): void
    {
        $batch = Batch::factory()->create();
        $user = User::factory()->admin()->create(['batch_id' => $batch->id]);

        $response = $this->actingAs($user)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->post(route('duty.switch'), ['duty' => Duty::BatchTreasurer->value]);

        $response->assertRedirect(route('treasury.batches.show', $batch));
        $response->assertSessionHas('active_duty', Duty::BatchTreasurer->value);
    }

    #[Test]
    public function switching_to_organiser_lands_on_operations(): void
    {
        $user = User::factory()->create();
        Activity::factory()->create()->organisers()->attach($user);

        $response = $this->actingAs($user)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->post(route('duty.switch'), ['duty' => Duty::Organiser->value]);

        $response->assertRedirect(route('operations.activities.index'));
        $response->assertSessionHas('active_duty', Duty::Organiser->value);
    }

    #[Test]
    public function switching_to_counter_lands_on_the_counter(): void
    {
        $user = User::factory()->counter()->create();

        $response = $this->actingAs($user)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->post(route('duty.switch'), ['duty' => Duty::Counter->value]);

        $response->assertRedirect(route('allocations.counter.index'));
        $response->assertSessionHas('active_duty', Duty::Counter->value);
    }

    #[Test]
    public function switching_to_a_duty_the_user_does_not_hold_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->post(route('duty.switch'), ['duty' => Duty::MainTreasurer->value])
            ->assertForbidden();
    }

    #[Test]
    public function returning_to_the_default_view_restores_the_account_view(): void
    {
        $user = User::factory()->superAdmin()->create();

        $response = $this->actingAs($user)
            ->withSession(['active_duty' => Duty::MainTreasurer->value])
            ->post(route('duty.switch'), ['duty' => Duty::DEFAULT_VALUE]);

        $response->assertRedirect(route('home'));
        $response->assertSessionHas('active_duty', Duty::DEFAULT_VALUE);
    }

    #[Test]
    public function a_guest_cannot_switch_duties(): void
    {
        $this->post(route('duty.switch'), ['duty' => Duty::MainTreasurer->value])
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function batch_treasurer_duty_scopes_the_participant_roster_to_their_batch(): void
    {
        $batch = Batch::factory()->create();
        $otherBatch = Batch::factory()->create();
        $user = User::factory()->admin()->create(['batch_id' => $batch->id]);

        Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Own Batch Member']);
        Participant::factory()->create(['batch_id' => $otherBatch->id, 'name' => 'Other Batch Member']);

        $response = $this->actingAs($user)
            ->withSession(['active_duty' => Duty::BatchTreasurer->value])
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertViewHas('canFilterByBatch', false);
        $response->assertSee('Own Batch Member');
        $response->assertDontSee('Other Batch Member');
    }

    #[Test]
    public function main_treasurer_duty_sees_every_batch(): void
    {
        $batch = Batch::factory()->create();
        $otherBatch = Batch::factory()->create();
        $user = User::factory()->mainTreasurer()->create();

        Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Own Batch Member']);
        Participant::factory()->create(['batch_id' => $otherBatch->id, 'name' => 'Other Batch Member']);

        $response = $this->actingAs($user)
            ->withSession(['active_duty' => Duty::MainTreasurer->value])
            ->get(route('participants.index'));

        $response->assertOk();
        $response->assertViewHas('canFilterByBatch', true);
        $response->assertSee('Own Batch Member');
        $response->assertSee('Other Batch Member');
    }

    #[Test]
    public function organiser_duty_only_lists_their_activities(): void
    {
        $user = User::factory()->create();
        $ownActivity = Activity::factory()->create(['name' => 'Own Activity']);
        $otherActivity = Activity::factory()->create(['name' => 'Other Activity']);
        $ownActivity->organisers()->attach($user);

        $response = $this->actingAs($user)
            ->withSession(['active_duty' => Duty::Organiser->value])
            ->get(route('operations.activities.index'));

        $response->assertOk();
        $response->assertSee('Own Activity');
        $response->assertDontSee('Other Activity');
    }

    #[Test]
    public function a_super_admin_acting_as_organiser_cannot_open_the_treasury(): void
    {
        $user = User::factory()->superAdmin()->create();
        Activity::factory()->create()->organisers()->attach($user);

        $this->actingAs($user)
            ->withSession(['active_duty' => Duty::Organiser->value])
            ->get(route('treasury.index'))
            ->assertRedirect(route('home'));
    }

    #[Test]
    public function organiser_duty_cannot_open_the_treasury(): void
    {
        $user = User::factory()->create();
        Activity::factory()->create()->organisers()->attach($user);

        $this->actingAs($user)
            ->withSession(['active_duty' => Duty::Organiser->value])
            ->get(route('treasury.index'))
            ->assertForbidden();
    }

    #[Test]
    public function batch_treasurer_duty_cannot_open_operations(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->withSession(['active_duty' => Duty::BatchTreasurer->value])
            ->get(route('operations.activities.index'))
            ->assertRedirect(route('home'));
    }

    #[Test]
    public function the_default_view_blocks_duty_areas_for_a_non_super_admin(): void
    {
        $user = User::factory()->mainTreasurer()->create();

        $this->actingAs($user)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('treasury.index'))
            ->assertRedirect(route('home'));
    }
}
