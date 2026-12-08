<?php

declare(strict_types=1);

namespace App\Operations\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\Vendor;
use PHPUnit\Framework\Attributes\Test;

final class ActivityVendorTest extends TestCase
{
    #[Test]
    public function when_no_vendors_exist_then_the_create_page_shows_the_vendor_empty_state(): void
    {
        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('operations.activities.create'));

        $response->assertOk();
        $response->assertSee('No vendors yet');
        $response->assertSee('Create a new vendor');
        $response->assertSee('name="vendor[name]"', false);
        $response->assertDontSee('name="vendor[email]"', false);
    }

    #[Test]
    public function when_vendors_exist_then_the_create_page_offers_them_with_autofill_details(): void
    {
        $vendor = Vendor::factory()->create([
            'name' => 'ABC Caterers',
            'contact_name' => 'Sunil Fernando',
            'phone' => '0771234567',
        ]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('operations.activities.create'));

        $response->assertOk();
        $response->assertSee('value="'.$vendor->id.'"', false);
        $response->assertSee('data-vendor-name="ABC Caterers"', false);
        $response->assertSee('data-vendor-contact-name="Sunil Fernando"', false);
        $response->assertSee('data-vendor-phone="0771234567"', false);
    }

    #[Test]
    public function when_a_manager_opens_an_activity_then_the_current_vendor_details_are_prefilled(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'ABC Caterers']);
        $activity = Activity::factory()->create(['vendor_id' => $vendor->id]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('operations.activities.show', $activity));

        $response->assertOk();
        $response->assertSee('value="'.$vendor->id.'"', false);
        $response->assertSee('value="ABC Caterers"', false);
    }

    #[Test]
    public function when_vendor_details_are_entered_then_a_vendor_is_created_and_linked_to_the_activity(): void
    {
        $response = $this->actingAs(User::factory()->mainTreasurer()->create())
            ->post(route('operations.activities.store'), [
                'name' => 'Lunch',
                'budget_amount' => 150000,
                'vendor_id' => 'new',
                'vendor' => [
                    'name' => '  ABC Caterers  ',
                    'contact_name' => 'Sunil Fernando',
                    'phone' => '0771234567',
                    'notes' => 'Tables and chairs included.',
                ],
            ]);

        $activity = Activity::query()->firstOrFail();
        $vendor = Vendor::query()->firstOrFail();

        $response->assertRedirect(route('operations.activities.show', $activity));
        $this->assertSame('ABC Caterers', $vendor->name);
        $this->assertSame('Sunil Fernando', $vendor->contact_name);
        $this->assertSame('0771234567', $vendor->phone);
        $this->assertSame($vendor->id, $activity->vendor_id);
    }

    #[Test]
    public function when_an_existing_vendor_is_selected_then_it_is_linked_without_being_duplicated(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'ABC Caterers']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->post(route('operations.activities.store'), [
                'name' => 'Lunch',
                'budget_amount' => 150000,
                'vendor_id' => $vendor->id,
            ]);

        $activity = Activity::query()->firstOrFail();

        $response->assertRedirect(route('operations.activities.show', $activity));
        $this->assertSame(1, Vendor::query()->count());
        $this->assertSame($vendor->id, $activity->vendor_id);
    }

    #[Test]
    public function when_an_existing_vendor_details_are_changed_then_the_vendor_is_updated(): void
    {
        $vendor = Vendor::factory()->create(['phone' => '0770000000']);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->post(route('operations.activities.store'), [
                'name' => 'Lunch',
                'budget_amount' => 150000,
                'vendor_id' => $vendor->id,
                'vendor' => [
                    'name' => $vendor->name,
                    'contact_name' => $vendor->contact_name,
                    'phone' => '0779999999',
                ],
            ]);

        $response->assertRedirect(route('operations.activities.show', Activity::query()->firstOrFail()));
        $this->assertSame(1, Vendor::query()->count());
        $this->assertSame('0779999999', $vendor->refresh()->phone);
    }

    #[Test]
    public function when_an_activity_is_updated_with_vendor_details_then_a_new_vendor_is_linked(): void
    {
        $oldVendor = Vendor::factory()->create(['name' => 'Old Caterers']);
        $activity = Activity::factory()->create(['vendor_id' => $oldVendor->id]);

        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->patch(route('operations.activities.update', $activity), [
                'name' => $activity->name,
                'budget_amount' => $activity->budget_amount,
                'vendor_id' => 'new',
                'vendor' => ['name' => 'New Caterers'],
            ]);

        $newVendor = Vendor::query()->where('name', 'New Caterers')->firstOrFail();

        $response->assertRedirect(route('operations.activities.show', $activity));
        $this->assertSame($newVendor->id, $activity->refresh()->vendor_id);
        $this->assertSame('Old Caterers', $oldVendor->refresh()->name);
    }

    #[Test]
    public function when_the_new_vendor_option_is_saved_without_details_then_the_activity_has_no_vendor(): void
    {
        $vendor = Vendor::factory()->create();
        $activity = Activity::factory()->create(['vendor_id' => $vendor->id]);

        $this->actingAs(User::factory()->superAdmin()->create())
            ->patch(route('operations.activities.update', $activity), [
                'name' => $activity->name,
                'budget_amount' => $activity->budget_amount,
                'vendor_id' => 'new',
            ]);

        $this->assertNull($activity->refresh()->vendor_id);
        $this->assertSame(1, Vendor::query()->count());
    }

    #[Test]
    public function when_vendor_details_are_given_without_a_name_then_the_activity_is_rejected(): void
    {
        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->post(route('operations.activities.store'), [
                'name' => 'Lunch',
                'budget_amount' => 150000,
                'vendor_id' => 'new',
                'vendor' => ['phone' => '0771234567'],
            ]);

        $response->assertSessionHasErrors([
            'vendor.name' => 'Enter a vendor name, or clear the extra vendor details.',
        ]);
        $this->assertSame(0, Vendor::query()->count());
        $this->assertSame(0, Activity::query()->count());
    }

    #[Test]
    public function when_an_unknown_vendor_is_selected_then_the_activity_is_rejected(): void
    {
        $response = $this->actingAs(User::factory()->superAdmin()->create())
            ->post(route('operations.activities.store'), [
                'name' => 'Lunch',
                'budget_amount' => 150000,
                'vendor_id' => 999,
            ]);

        $response->assertSessionHasErrors('vendor_id');
        $this->assertSame(0, Activity::query()->count());
    }
}
