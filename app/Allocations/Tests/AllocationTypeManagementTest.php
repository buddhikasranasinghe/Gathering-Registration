<?php

declare(strict_types=1);

namespace App\Allocations\Tests;

use App\Allocations\Entities\AllocationType;
use App\Foundation\Tests\TestCase;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;

final class AllocationTypeManagementTest extends TestCase
{
    #[Test]
    public function when_a_super_admin_views_allocation_types_then_the_list_is_shown(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $allocationType = AllocationType::factory()->create(['name' => 'Morning Snack']);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSee($allocationType->name);
    }

    #[Test]
    public function when_a_main_treasurer_acts_as_main_treasurer_then_allocation_types_are_accessible(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $this->actingAs($mainTreasurer)
            ->withSession(['active_duty' => Duty::MainTreasurer->value])
            ->get(route('allocations.types.index'))
            ->assertOk();
    }

    #[Test]
    public function when_a_main_treasurer_is_in_the_default_view_then_allocation_types_redirect_home(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $this->actingAs($mainTreasurer)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'))
            ->assertRedirect(route('home'));
    }

    #[Test]
    public function when_a_batch_treasurer_opens_allocation_types_then_the_request_is_forbidden(): void
    {
        $batchTreasurer = User::factory()->admin()->create();

        $this->actingAs($batchTreasurer)
            ->withSession(['active_duty' => Duty::BatchTreasurer->value])
            ->get(route('allocations.types.index'))
            ->assertForbidden();
    }

    #[Test]
    public function when_an_organiser_opens_allocation_types_then_the_request_is_forbidden(): void
    {
        $organiser = User::factory()->create();
        Activity::factory()->create()->organisers()->attach($organiser);

        $this->actingAs($organiser)
            ->withSession(['active_duty' => Duty::Organiser->value])
            ->get(route('allocations.types.index'))
            ->assertForbidden();
    }

    #[Test]
    public function when_a_guest_views_allocation_types_then_the_request_redirects_to_login(): void
    {
        $this->get(route('allocations.types.index'))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function when_a_super_admin_creates_an_allocation_type_then_the_normalized_name_is_saved(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->post(route('allocations.types.store'), [
                'name' => '  Morning   Snack ',
                'per_attendee_quantity' => 1,
            ]);

        $this->assertAllocationTypeWasCreated($response, 'Morning Snack');
    }

    #[Test]
    public function when_a_main_treasurer_creates_an_allocation_type_then_it_is_saved(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $response = $this->actingAs($mainTreasurer)
            ->withSession(['active_duty' => Duty::MainTreasurer->value])
            ->post(route('allocations.types.store'), [
                'name' => 'Lunch',
                'per_attendee_quantity' => 2,
            ]);

        $this->assertAllocationTypeWasCreated($response, 'Lunch');
    }

    #[Test]
    public function when_an_allocation_type_name_is_duplicated_then_it_is_rejected(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        AllocationType::factory()->create(['name' => 'Morning Snack']);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->post(route('allocations.types.store'), [
                'name' => 'Morning Snack',
                'per_attendee_quantity' => 1,
            ]);

        $response->assertSessionHasErrors('name');
        $this->assertSame(1, AllocationType::query()->count());
    }

    #[Test]
    public function when_the_per_attendee_quantity_is_below_one_then_it_is_rejected(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->post(route('allocations.types.store'), [
                'name' => 'Photos',
                'per_attendee_quantity' => 0,
            ]);

        $response->assertSessionHasErrors('per_attendee_quantity');
        $this->assertSame(0, AllocationType::query()->count());
    }

    #[Test]
    public function when_an_allocation_type_is_updated_then_the_new_values_are_saved(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $allocationType = AllocationType::factory()->create(['name' => 'Morning Snack']);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->patch(route('allocations.types.update', $allocationType), [
                'name' => 'Lunch',
                'per_attendee_quantity' => 3,
            ]);

        $response->assertRedirect(route('allocations.types.index'));
        $allocationType->refresh();
        $this->assertSame('Lunch', $allocationType->name);
        $this->assertSame(3, $allocationType->per_attendee_quantity);
    }

    #[Test]
    public function when_an_allocation_type_is_toggled_then_its_status_flips(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $allocationType = AllocationType::factory()->create(['is_active' => true]);

        $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->patch(route('allocations.types.toggle', $allocationType))
            ->assertRedirect();

        $this->assertFalse($allocationType->refresh()->is_active);
    }

    #[Test]
    public function when_a_super_admin_views_the_list_then_the_allocation_form_popup_is_available(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $allocationType = AllocationType::factory()->create(['name' => 'Morning Snack']);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSee('id="allocation-type-form"', false);
        $response->assertSee('data-allocation-type-form-mode="create"', false);
        $response->assertSee('data-allocation-type-form-mode="edit"', false);
        $response->assertSee('data-action="'.route('allocations.types.update', $allocationType).'"', false);
        $response->assertDontSee('data-slide-over-auto-open', false);
    }

    #[Test]
    public function when_creating_an_allocation_type_fails_validation_then_the_popup_reopens_with_the_old_input(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->from(route('allocations.types.index'))
            ->followingRedirects()
            ->post(route('allocations.types.store'), [
                'name' => '',
                'per_attendee_quantity' => 7,
            ])
            ->assertOk()
            ->assertSee('data-slide-over-auto-open', false)
            ->assertSee('value="7"', false);
    }

    #[Test]
    public function when_updating_an_allocation_type_fails_validation_then_the_popup_reopens_in_edit_mode(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $allocationType = AllocationType::factory()->create(['name' => 'Morning Snack']);

        $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->from(route('allocations.types.index'))
            ->followingRedirects()
            ->patch(route('allocations.types.update', $allocationType), [
                '_allocation_type_id' => $allocationType->id,
                'name' => 'Morning Snack',
                'per_attendee_quantity' => 0,
            ])
            ->assertOk()
            ->assertSee('data-slide-over-auto-open', false)
            ->assertSee('action="'.route('allocations.types.update', $allocationType).'"', false)
            ->assertSee('value="PATCH"', false)
            ->assertSee('Save changes');
    }

    private function assertAllocationTypeWasCreated(TestResponse $response, string $name): void
    {
        $response->assertRedirect(route('allocations.types.index'));
        $this->assertDatabaseHas('allocation_types', ['name' => $name]);
    }
}
