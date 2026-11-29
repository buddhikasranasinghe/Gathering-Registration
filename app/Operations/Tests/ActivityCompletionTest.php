<?php

declare(strict_types=1);

namespace App\Operations\Tests;

use App\Audit\Entities\AuditLog;
use App\Foundation\Tests\TestCase;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use PHPUnit\Framework\Attributes\Test;

final class ActivityCompletionTest extends TestCase
{
    #[Test]
    public function test_manager_marks_an_activity_as_completed_and_the_change_is_audited(): void
    {
        $activity = Activity::factory()->create(['name' => 'Lunch']);
        $manager = User::factory()->superAdmin()->create(['name' => 'Dinesh Perera']);

        $response = $this->actingAs($manager)->patch(
            route('operations.activities.completion.toggle', $activity),
        );

        $response->assertRedirect(route('operations.activities.show', $activity));
        $response->assertSessionHas('status', 'Lunch was marked as completed.');

        $saved = $activity->fresh();

        $this->assertNotNull($saved->completed_at);
        $this->assertSame($manager->id, $saved->completed_by);
        $this->assertTrue($saved->isCompleted());
        $this->assertSame(1, AuditLog::query()
            ->where('subject_type', Activity::class)
            ->where('subject_id', $activity->id)
            ->where('description', 'updated')
            ->count());
    }

    #[Test]
    public function test_manager_marks_a_completed_activity_as_not_completed(): void
    {
        $activity = Activity::factory()->completed()->create(['name' => 'Photography']);
        $manager = User::factory()->mainTreasurer()->create();

        $response = $this->actingAs($manager)->patch(
            route('operations.activities.completion.toggle', $activity),
        );

        $response->assertSessionHas('status', 'Photography was marked as not completed.');

        $saved = $activity->fresh();

        $this->assertNull($saved->completed_at);
        $this->assertNull($saved->completed_by);
        $this->assertFalse($saved->isCompleted());
    }

    #[Test]
    public function test_organiser_cannot_change_activity_completion(): void
    {
        $activity = Activity::factory()->create();
        $organiser = User::factory()->create();
        $activity->organisers()->attach($organiser);

        $response = $this->actingAs($organiser)->patch(
            route('operations.activities.completion.toggle', $activity),
        );

        $response->assertForbidden();
        $this->assertFalse($activity->fresh()->isCompleted());
    }

    #[Test]
    public function test_activity_page_shows_completion_control_to_a_manager(): void
    {
        $activity = Activity::factory()->create(['name' => 'Logistics']);
        $manager = User::factory()->superAdmin()->create();

        $response = $this->actingAs($manager)->get(route('operations.activities.show', $activity));

        $response->assertOk();
        $response->assertSeeText('Not completed');
        $response->assertSeeText('Mark as completed');
        $response->assertSee(route('operations.activities.completion.toggle', $activity), false);
    }
}
