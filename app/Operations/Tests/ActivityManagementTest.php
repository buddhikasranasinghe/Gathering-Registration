<?php

declare(strict_types=1);

namespace App\Operations\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Entities\Vendor;
use PHPUnit\Framework\Attributes\Test;

final class ActivityManagementTest extends TestCase
{
    #[Test]
    public function when_a_super_admin_views_activities_then_budgets_and_totals_are_shown(): void
    {
        $activity = Activity::factory()->create([
            'name' => 'Morning Snack',
            'budget_amount' => 50000,
        ]);
        ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 20000]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('operations.activities.index'));

        $response->assertOk();
        $response->assertSee('Morning Snack');
        $response->assertSee('50,000.00');
        $response->assertSee('20,000.00');
    }

    #[Test]
    public function when_a_main_treasurer_creates_an_activity_then_it_is_saved_with_its_budget(): void
    {
        $vendor = Vendor::factory()->create();

        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->post(route('operations.activities.store'), [
                'name' => '  Lunch  ',
                'scheduled_at' => '2026-12-01',
                'budget_amount' => 150000,
                'agreed_amount' => 120000,
                'vendor_id' => $vendor->id,
                'notes' => 'Tables and chairs included.',
            ]);

        $activity = Activity::query()->firstOrFail();

        $response->assertRedirect(route('operations.activities.show', $activity));
        $this->assertSame('Lunch', $activity->name);
        $this->assertSame($vendor->id, $activity->vendor_id);
        $this->assertSame('150000.00', $activity->budget_amount);
        $this->assertSame('120000.00', $activity->agreed_amount);
        $this->assertSame('2026-12-01', $activity->scheduled_at->toDateString());
    }

    #[Test]
    public function when_a_schedule_includes_a_time_then_it_is_rejected(): void
    {
        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->post(route('operations.activities.store'), [
                'name' => 'Lunch',
                'scheduled_at' => '2026-12-01T12:30',
                'budget_amount' => 150000,
            ]);

        $response->assertSessionHasErrors('scheduled_at');
        $this->assertSame(0, Activity::query()->count());
    }

    #[Test]
    public function when_an_activity_is_viewed_then_only_the_schedule_date_is_shown(): void
    {
        $activity = Activity::factory()->create([
            'name' => 'Lunch',
            'scheduled_at' => '2026-12-01 12:30:00',
        ]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('operations.activities.show', $activity));

        $response->assertOk();
        $response->assertSee('01 Dec 2026');
        $response->assertDontSee('12:30');
    }

    #[Test]
    public function when_a_manager_updates_an_activity_then_the_new_budget_is_saved(): void
    {
        $activity = Activity::factory()->create(['budget_amount' => 50000]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->patch(route('operations.activities.update', $activity), [
                'name' => $activity->name,
                'budget_amount' => 75000,
                'agreed_amount' => 70000,
            ]);

        $response->assertRedirect(route('operations.activities.show', $activity));
        $activity->refresh();
        $this->assertSame('75000.00', $activity->budget_amount);
        $this->assertSame('70000.00', $activity->agreed_amount);
    }

    #[Test]
    public function when_a_negative_budget_is_submitted_then_it_is_rejected(): void
    {
        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->post(route('operations.activities.store'), [
                'name' => 'Lunch',
                'budget_amount' => -1,
            ]);

        $response->assertSessionHasErrors('budget_amount');
        $this->assertSame(0, Activity::query()->count());
    }

    #[Test]
    public function when_an_assigned_organiser_views_the_list_then_only_their_activity_is_shown(): void
    {
        $organiser = User::factory()->create();
        $assigned = Activity::factory()->create(['name' => 'Morning Snack']);
        $other = Activity::factory()->create(['name' => 'Photo Session']);
        $assigned->organisers()->attach($organiser);

        $response = $this->actingAs($organiser)->get(route('operations.activities.index'));

        $response->assertOk();
        $response->assertSee('Morning Snack');
        $response->assertDontSee('Photo Session');
    }

    #[Test]
    public function when_an_assigned_organiser_opens_their_activity_then_it_is_shown(): void
    {
        $organiser = User::factory()->create();
        $activity = Activity::factory()->create(['name' => 'Lunch']);
        $activity->organisers()->attach($organiser);

        $response = $this->actingAs($organiser)
            ->get(route('operations.activities.show', $activity));

        $response->assertOk();
        $response->assertSee('Lunch');
    }

    #[Test]
    public function when_an_unassigned_user_opens_an_activity_then_they_are_sent_home(): void
    {
        $activity = Activity::factory()->create();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('operations.activities.show', $activity));

        $response->assertRedirect(route('home'));
    }

    #[Test]
    public function when_a_user_without_operations_access_opens_the_list_then_they_are_sent_home(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->get(route('operations.activities.index'));

        $response->assertRedirect(route('home'));
    }

    #[Test]
    public function when_an_organiser_tries_to_create_an_activity_then_the_request_is_forbidden(): void
    {
        $organiser = User::factory()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);

        $response = $this->actingAs($organiser)
            ->post(route('operations.activities.store'), [
                'name' => 'Dinner',
                'budget_amount' => 1000,
            ]);

        $response->assertForbidden();
        $this->assertSame(1, Activity::query()->count());
    }

    #[Test]
    public function when_a_manager_opens_the_create_page_then_the_activity_form_is_shown(): void
    {
        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('operations.activities.create'));

        $response->assertOk();
        $response->assertSee('Add activity');
        $response->assertSee('Allocated budget');
        $response->assertDontSee('name="kind"', false);
    }

    #[Test]
    public function when_a_manager_opens_an_activity_then_the_budget_payments_and_organiser_form_are_shown(): void
    {
        $activity = Activity::factory()->create(['name' => 'Lunch']);
        ActivityExpense::factory()->create(['activity_id' => $activity->id, 'amount' => 15000]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('operations.activities.show', $activity));

        $response->assertOk();
        $response->assertSee('Lunch');
        $response->assertSee('Add a payment');
        $response->assertSee('Assign organisers');
        $response->assertSee('15,000.00');
    }

    #[Test]
    public function when_a_manager_opens_the_edit_page_then_the_current_budget_is_shown(): void
    {
        $activity = Activity::factory()->create(['budget_amount' => 42000]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('operations.activities.edit', $activity));

        $response->assertOk();
        $response->assertSee('Edit activity');
        $response->assertSee('42000.00');
    }

    #[Test]
    public function when_a_guest_opens_operations_then_the_request_redirects_to_login(): void
    {
        $response = $this->get(route('operations.activities.index'));

        $response->assertRedirect(route('login'));
    }
}
