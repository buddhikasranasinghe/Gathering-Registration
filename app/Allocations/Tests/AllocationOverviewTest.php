<?php

declare(strict_types=1);

namespace App\Allocations\Tests;

use App\Allocations\Entities\AllocationIssue;
use App\Allocations\Entities\AllocationType;
use App\Foundation\Tests\TestCase;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Batch;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantRelation;
use PHPUnit\Framework\Attributes\Test;

final class AllocationOverviewTest extends TestCase
{
    #[Test]
    public function when_tickets_are_issued_then_needed_counts_people_covered_by_them(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        AllocationType::factory()->create(['name' => 'Morning Snack', 'per_attendee_quantity' => 1]);

        $single = Participant::factory()->create();
        $this->ticketFor($single);

        $couple = Participant::factory()->create();
        Participant::factory()->relationTo($couple, ParticipantRelation::Spouse)->create();
        $this->ticketFor($couple);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSee('data-needed="3"', false);
    }

    #[Test]
    public function when_people_are_not_coming_or_have_no_ticket_then_they_are_excluded(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        AllocationType::factory()->create(['per_attendee_quantity' => 1]);

        $couple = Participant::factory()->create();
        Participant::factory()->relationTo($couple, ParticipantRelation::Spouse)->create();
        $this->ticketFor($couple);

        Participant::factory()->create();
        Participant::factory()->tentative()->create();

        Participant::factory()->relationTo($couple, ParticipantRelation::Child)->tentative()->create();
        Participant::factory()->archived()->create();
        Participant::factory()->create(['attendance_status' => AttendanceStatus::NotAttending]);

        $deactivatedHolder = Participant::factory()->create();
        IssuedTicket::factory()->deactivated()->create(['participant_id' => $deactivatedHolder->id]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSee('data-needed="2"', false);
    }

    #[Test]
    public function when_no_tickets_are_issued_then_needed_is_zero(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        AllocationType::factory()->create(['per_attendee_quantity' => 2]);

        Participant::factory()->count(4)->create();

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSee('data-needed="0"', false);
        $response->assertSee('No active tickets yet.');
    }

    #[Test]
    public function when_the_overview_is_shown_then_issued_is_zero_and_remaining_equals_needed(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        AllocationType::factory()->create(['per_attendee_quantity' => 2]);

        $holder = Participant::factory()->create();
        Participant::factory()->relationTo($holder, ParticipantRelation::Spouse)->create();
        $this->ticketFor($holder);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSee('data-needed="4"', false);
        $response->assertSee('data-issued="0"', false);
        $response->assertSee('data-remaining="4"', false);
    }

    #[Test]
    public function when_the_breakdown_is_opened_then_rows_are_grouped_by_batch(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $allocationType = AllocationType::factory()->create(['per_attendee_quantity' => 2]);

        $batchA = Batch::factory()->create(['name' => 'Batch A']);
        $batchB = Batch::factory()->create(['name' => 'Batch B']);

        $this->ticketFor(Participant::factory()->create(['batch_id' => $batchA->id]));

        $couple = Participant::factory()->create(['batch_id' => $batchB->id]);
        Participant::factory()->relationTo($couple, ParticipantRelation::Spouse)->create();
        $this->ticketFor($couple);

        $this->ticketFor(Participant::factory()->create());

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSee('data-slide-over-open="allocation-breakdown-'.$allocationType->id.'"', false);
        $response->assertSee('data-tabs-track-url="false"', false);
        $response->assertSee('data-tab="needed"', false);
        $response->assertSee('data-tab="issued"', false);
        $response->assertSee('Batch A');
        $response->assertSee('Batch B');
        $response->assertSee('Unassigned');
        $response->assertSee('data-batch-people="2"', false);
        $response->assertSee('data-batch-needed="4"', false);
        $response->assertSee('data-breakdown-total="8"', false);
        $response->assertSee('data-breakdown-issued-total="0"', false);
        $response->assertSee('data-batch-issued="0"', false);
        $response->assertSee('data-batch-remaining="4"', false);
    }

    #[Test]
    public function when_a_batch_has_a_ticket_but_no_attending_people_then_it_is_shown_with_zero(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        AllocationType::factory()->create(['per_attendee_quantity' => 3]);

        $batch = Batch::factory()->create(['name' => 'Batch Zero']);
        $holder = Participant::factory()->create([
            'batch_id' => $batch->id,
            'attendance_status' => AttendanceStatus::Tentative,
        ]);
        $this->ticketFor($holder);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSee('Batch Zero');
        $response->assertSee('data-batch-people="0"', false);
        $response->assertSee('data-batch-tickets="1"', false);
        $response->assertSee('data-batch-needed="0"', false);
    }

    #[Test]
    public function when_allocation_units_are_issued_then_the_card_shows_issued_and_remaining(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $allocationType = AllocationType::factory()->create(['per_attendee_quantity' => 2]);

        $holder = Participant::factory()->create();
        Participant::factory()->relationTo($holder, ParticipantRelation::Spouse)->create();
        $ticket = $this->ticketFor($holder);

        AllocationIssue::factory()->create([
            'issued_ticket_id' => $ticket->id,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 3,
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSee('data-needed="4"', false);
        $response->assertSee('data-issued="3"', false);
        $response->assertSee('data-remaining="1"', false);
        $response->assertSee('data-batch-issued="3"', false);
        $response->assertSee('data-batch-remaining="1"', false);
        $response->assertSee('data-breakdown-issued-total="3"', false);
    }

    #[Test]
    public function when_the_issued_ticket_is_deactivated_then_its_issued_units_are_ignored(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $allocationType = AllocationType::factory()->create(['per_attendee_quantity' => 2]);

        $ticket = IssuedTicket::factory()->deactivated()->create();

        AllocationIssue::factory()->create([
            'issued_ticket_id' => $ticket->id,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 2,
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSee('data-needed="0"', false);
        $response->assertSee('data-issued="0"', false);
    }

    #[Test]
    public function when_allocation_types_exist_then_each_one_is_shown_as_a_card(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        AllocationType::factory()->create(['name' => 'Lunch']);
        AllocationType::factory()->inactive()->create(['name' => 'Morning Snack']);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSeeInOrder(['Lunch', 'Morning Snack']);
        $response->assertSee('Active');
        $response->assertSee('Inactive');
        $response->assertDontSee('<table', false);
    }

    #[Test]
    public function when_the_form_popup_is_shown_then_total_and_sort_order_fields_are_gone(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.types.index'));

        $response->assertOk();
        $response->assertSee('name="per_attendee_quantity"', false);
        $response->assertDontSee('name="total_quantity"', false);
        $response->assertDontSee('name="sort_order"', false);
    }

    private function ticketFor(Participant $participant): IssuedTicket
    {
        return IssuedTicket::factory()->create([
            'participant_id' => $participant->id,
            'attendees' => [['name' => $participant->name, 'relation' => null]],
        ]);
    }
}
