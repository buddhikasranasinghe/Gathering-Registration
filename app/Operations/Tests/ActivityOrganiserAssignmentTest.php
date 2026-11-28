<?php

declare(strict_types=1);

namespace App\Operations\Tests;

use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use PHPUnit\Framework\Attributes\Test;

final class ActivityOrganiserAssignmentTest extends TestCase
{
    #[Test]
    public function when_a_main_treasurer_assigns_organisers_then_the_users_are_attached(): void
    {
        $manager = User::factory()->mainTreasurer()->create();
        $activity = Activity::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();

        $response = $this->actingAs($manager)
            ->patch(route('operations.activities.organisers.update', $activity), [
                'organiser_ids' => [$first->id, $second->id],
            ]);

        $response->assertRedirect(route('operations.activities.show', $activity));
        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            $activity->organisers()->pluck('users.id')->all(),
        );
        $this->assertDatabaseHas('activity_organisers', [
            'activity_id' => $activity->id,
            'user_id' => $first->id,
            'assigned_by' => $manager->id,
        ]);
    }

    #[Test]
    public function when_an_assigned_organiser_tries_to_assign_organisers_then_the_request_is_forbidden(): void
    {
        $organiser = User::factory()->create();
        $other = User::factory()->create();
        $activity = Activity::factory()->create();
        $activity->organisers()->attach($organiser);

        $response = $this->actingAs($organiser)
            ->patch(route('operations.activities.organisers.update', $activity), [
                'organiser_ids' => [$other->id],
            ]);

        $response->assertForbidden();
        $this->assertFalse($activity->organisers()->whereKey($other->id)->exists());
    }

    #[Test]
    public function when_an_organiser_is_assigned_then_they_can_open_the_activity(): void
    {
        $activity = Activity::factory()->create();
        $organiser = User::factory()->create();

        $this->actingAs(User::factory()->superAdmin()->create())
            ->patch(route('operations.activities.organisers.update', $activity), [
                'organiser_ids' => [$organiser->id],
            ]);

        $this->actingAs($organiser)
            ->get(route('operations.activities.show', $activity))
            ->assertOk();
    }
}
