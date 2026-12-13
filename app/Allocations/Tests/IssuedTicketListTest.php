<?php

declare(strict_types=1);

namespace App\Allocations\Tests;

use App\Allocations\Entities\AllocationIssue;
use App\Allocations\Entities\AllocationType;
use App\Foundation\Tests\TestCase;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Batch;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantRelation;
use PHPUnit\Framework\Attributes\Test;

final class IssuedTicketListTest extends TestCase
{
    #[Test]
    public function when_a_super_admin_views_issued_tickets_then_tickets_from_every_batch_are_shown(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $ticketA = $this->ticketForBatch(Batch::factory()->create(), 'GATH-2026-00001');
        $ticketB = $this->ticketForBatch(Batch::factory()->create(), 'GATH-2026-00002');

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee($ticketA->ticket_number);
        $response->assertSee($ticketB->ticket_number);
    }

    #[Test]
    public function when_a_main_treasurer_views_issued_tickets_then_tickets_from_every_batch_are_shown(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();
        $ticketA = $this->ticketForBatch(Batch::factory()->create(), 'GATH-2026-00001');
        $ticketB = $this->ticketForBatch(Batch::factory()->create(), 'GATH-2026-00002');

        $response = $this->actingAs($mainTreasurer)
            ->withSession(['active_duty' => Duty::MainTreasurer->value])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee($ticketA->ticket_number);
        $response->assertSee($ticketB->ticket_number);
    }

    #[Test]
    public function when_a_batch_treasurer_views_issued_tickets_then_only_their_batch_is_shown(): void
    {
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);
        $ownTicket = $this->ticketForBatch($batch, 'GATH-2026-00001');
        $otherTicket = $this->ticketForBatch(Batch::factory()->create(), 'GATH-2026-00002');

        $response = $this->actingAs($batchTreasurer)
            ->withSession(['active_duty' => Duty::BatchTreasurer->value])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee($ownTicket->ticket_number);
        $response->assertDontSee($otherTicket->ticket_number);
    }

    #[Test]
    public function when_a_batch_treasurer_has_no_batch_then_no_tickets_are_shown(): void
    {
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => null]);
        $ticket = $this->ticketForBatch(Batch::factory()->create(), 'GATH-2026-00001');

        $response = $this->actingAs($batchTreasurer)
            ->withSession(['active_duty' => Duty::BatchTreasurer->value])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertDontSee($ticket->ticket_number);
        $response->assertSee('No active tickets found');
    }

    #[Test]
    public function when_a_batch_treasurer_is_in_the_default_view_then_issued_tickets_redirect_home(): void
    {
        $batchTreasurer = User::factory()->admin()->create();

        $this->actingAs($batchTreasurer)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'))
            ->assertRedirect(route('home'));
    }

    #[Test]
    public function when_an_organiser_opens_issued_tickets_then_the_request_is_forbidden(): void
    {
        $organiser = User::factory()->create();
        Activity::factory()->create()->organisers()->attach($organiser);

        $this->actingAs($organiser)
            ->withSession(['active_duty' => Duty::Organiser->value])
            ->get(route('allocations.tickets.index'))
            ->assertForbidden();
    }

    #[Test]
    public function when_searching_by_ticket_number_then_only_matching_tickets_are_shown(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $first = IssuedTicket::factory()->create(['ticket_number' => 'GATH-2026-00001']);
        $second = IssuedTicket::factory()->create(['ticket_number' => 'GATH-2026-00002']);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index', ['search' => '00002']));

        $response->assertSee($second->ticket_number);
        $response->assertDontSee($first->ticket_number);
    }

    #[Test]
    public function when_a_ticket_is_deactivated_then_it_is_not_shown(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $active = IssuedTicket::factory()->create(['ticket_number' => 'GATH-2026-00010']);
        $deactivated = IssuedTicket::factory()->deactivated()->create(['ticket_number' => 'GATH-2026-00011']);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertSee($active->ticket_number);
        $response->assertDontSee($deactivated->ticket_number);
    }

    #[Test]
    public function when_a_ticket_is_listed_then_the_table_only_shows_ticket_details(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        AllocationType::factory()->create(['name' => 'Morning Snack', 'per_attendee_quantity' => 2]);

        $ticket = IssuedTicket::factory()->create([
            'ticket_number' => 'GATH-2026-00042',
            'attendees' => [
                ['name' => 'Nimal Perera', 'relation' => null],
                ['name' => 'Kamala Perera', 'relation' => 'spouse'],
            ],
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee('GATH-2026-00042');
        $response->assertSee('Nimal Perera, Kamala Perera');
        $response->assertSee('<th scope="col" class="px-4 py-3">Ticket</th>', false);
        $response->assertSee('<th scope="col" class="px-4 py-3">Holder</th>', false);
        $response->assertSee('<th scope="col" class="px-4 py-3">Attendees</th>', false);
        $response->assertSee('<th scope="col" class="px-4 py-3">Issued</th>', false);
        $response->assertDontSee('<th scope="col" class="px-4 py-3">Morning Snack</th>', false);
        $response->assertDontSee('data-entitlement', false);
        $response->assertSee('data-slide-over-open="ticket-detail-'.$ticket->id.'"', false);
    }

    #[Test]
    public function when_a_ticket_detail_is_opened_then_covered_people_and_issued_allocations_are_shown(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $snack = AllocationType::factory()->create(['name' => 'Morning Snack', 'per_attendee_quantity' => 2]);
        $lunch = AllocationType::factory()->create(['name' => 'Lunch', 'per_attendee_quantity' => 1]);

        $ticket = IssuedTicket::factory()->create([
            'ticket_number' => 'GATH-2026-00042',
            'attendees' => [
                ['name' => 'Nimal Perera', 'relation' => null],
                ['name' => 'Kamala Perera', 'relation' => 'spouse'],
            ],
        ]);

        AllocationIssue::factory()->create([
            'issued_ticket_id' => $ticket->id,
            'allocation_type_id' => $snack->id,
            'quantity' => 3,
            'issued_by_name' => 'Counter Officer',
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee('data-slide-over-open="ticket-detail-'.$ticket->id.'"', false);
        $response->assertSee('data-slide-over-row', false);
        $response->assertSee('Covered people');
        $response->assertSee('Kamala Perera');
        $response->assertSee('spouse');
        $response->assertSee('data-ticket-allocation="'.$snack->id.'"', false);
        $response->assertSee('data-ticket-entitled="4"', false);
        $response->assertSee('data-ticket-issued="3"', false);
        $response->assertSee('data-ticket-remaining="1"', false);
        $response->assertSee('Issued by Counter Officer');
        $response->assertSee('data-ticket-allocation="'.$lunch->id.'"', false);
        $response->assertSee('data-ticket-issued="0"', false);
    }

    #[Test]
    public function when_household_members_change_after_the_ticket_was_issued_then_the_snapshot_is_still_shown(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        AllocationType::factory()->create();

        $holder = Participant::factory()->create(['name' => 'Nimal Perera']);
        IssuedTicket::factory()->create([
            'participant_id' => $holder->id,
            'attendees' => [['name' => 'Nimal Perera', 'relation' => null]],
        ]);

        Participant::factory()->relationTo($holder, ParticipantRelation::Spouse)->create(['name' => 'Kamala Perera']);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee('Nimal Perera');
        $response->assertDontSee('Kamala Perera');
    }

    #[Test]
    public function when_an_allocation_type_is_inactive_then_its_issues_are_not_shown_in_the_detail(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $inactive = AllocationType::factory()->inactive()->create(['name' => 'Old Photo Allocation']);

        $ticket = IssuedTicket::factory()->create([
            'attendees' => [['name' => 'Nimal Perera', 'relation' => null]],
        ]);

        AllocationIssue::factory()->create([
            'issued_ticket_id' => $ticket->id,
            'allocation_type_id' => $inactive->id,
            'quantity' => 1,
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertDontSee('Old Photo Allocation');
        $response->assertDontSee('data-ticket-allocation="'.$inactive->id.'"', false);
    }

    #[Test]
    public function when_tickets_are_issued_then_attendance_counts_attending_covered_people(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $holder = Participant::factory()->create(['name' => 'A Person', 'attended_at' => now()]);
        Participant::factory()->relationTo($holder, ParticipantRelation::Spouse)->create(['name' => 'B Spouse']);
        $other = Participant::factory()->create(['name' => 'C Person', 'attended_at' => now()]);

        IssuedTicket::factory()->create([
            'participant_id' => $holder->id,
            'attendees' => [
                ['name' => 'A Person', 'relation' => null],
                ['name' => 'B Spouse', 'relation' => 'spouse'],
            ],
        ]);
        IssuedTicket::factory()->create([
            'participant_id' => $other->id,
            'attendees' => [['name' => 'C Person', 'relation' => null]],
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee('data-attendance-expected="3"', false);
        $response->assertSee('data-attendance-attended="2"', false);
        $response->assertSee('data-attendance-pending="1"', false);
    }

    #[Test]
    public function when_covered_people_are_not_attending_then_they_are_left_out_of_the_attendance_counts(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $holder = Participant::factory()->create(['name' => 'A Person']);
        Participant::factory()->relationTo($holder, ParticipantRelation::Spouse)->create([
            'name' => 'D Absent',
            'attendance_status' => AttendanceStatus::NotAttending,
            'attended_at' => now(),
        ]);
        Participant::factory()->relationTo($holder, ParticipantRelation::Spouse)->create([
            'name' => 'E Maybe',
            'attendance_status' => AttendanceStatus::Tentative,
        ]);

        IssuedTicket::factory()->create([
            'participant_id' => $holder->id,
            'attendees' => [
                ['name' => 'A Person', 'relation' => null],
                ['name' => 'D Absent', 'relation' => 'spouse'],
                ['name' => 'E Maybe', 'relation' => 'spouse'],
            ],
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee('data-attendance-expected="1"', false);
        $response->assertSee('data-attendance-attended="0"', false);
        $response->assertSee('data-attendance-pending="1"', false);
    }

    #[Test]
    public function when_the_attendance_breakdown_is_shown_then_rows_are_grouped_by_batch(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $batchA = Batch::factory()->create(['name' => 'Batch A']);
        $batchB = Batch::factory()->create(['name' => 'Batch B']);

        $arrived = Participant::factory()->for($batchA)->create(['name' => 'Arrived Person', 'attended_at' => now()]);
        $pending = Participant::factory()->for($batchB)->create(['name' => 'Pending Person']);

        IssuedTicket::factory()->create([
            'participant_id' => $arrived->id,
            'attendees' => [['name' => 'Arrived Person', 'relation' => null]],
        ]);
        IssuedTicket::factory()->create([
            'participant_id' => $pending->id,
            'attendees' => [['name' => 'Pending Person', 'relation' => null]],
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee('data-batch-name="Batch A"', false);
        $response->assertSee('data-batch-attended="1"', false);
        $response->assertSee('data-batch-pending="0"', false);
        $response->assertSee('data-batch-name="Batch B"', false);
        $response->assertSee('data-batch-pending="1"', false);
    }

    #[Test]
    public function when_the_attendance_breakdown_is_opened_then_people_are_listed_with_phone_numbers(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $arrived = Participant::factory()->create([
            'name' => 'Arrived Person',
            'phone' => '0771234567',
            'attended_at' => now(),
        ]);
        $pending = Participant::factory()->create([
            'name' => 'Pending Person',
            'phone' => '0777654321',
        ]);

        IssuedTicket::factory()->create([
            'participant_id' => $arrived->id,
            'attendees' => [['name' => 'Arrived Person', 'relation' => null]],
        ]);
        IssuedTicket::factory()->create([
            'participant_id' => $pending->id,
            'attendees' => [['name' => 'Pending Person', 'relation' => null]],
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee('data-panel-person="attended:Arrived Person"', false);
        $response->assertDontSee('data-panel-person="pending:Arrived Person"', false);
        $response->assertSee('data-panel-person="pending:Pending Person"', false);
        $response->assertDontSee('data-panel-person="attended:Pending Person"', false);
        $response->assertSee('tel:0777654321', false);
    }

    #[Test]
    public function when_a_covered_person_has_no_batch_then_the_breakdown_shows_unassigned(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $holder = Participant::factory()->create(['name' => 'No Batch Person']);

        IssuedTicket::factory()->create([
            'participant_id' => $holder->id,
            'attendees' => [['name' => 'No Batch Person', 'relation' => null]],
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee('data-batch-name="Unassigned"', false);
    }

    #[Test]
    public function when_a_batch_treasurer_views_attendance_then_only_their_batch_is_counted(): void
    {
        $batch = Batch::factory()->create();
        $batchTreasurer = User::factory()->admin()->create(['batch_id' => $batch->id]);
        $ownHolder = Participant::factory()->create(['batch_id' => $batch->id, 'name' => 'Own Person']);
        $otherHolder = Participant::factory()->create(['name' => 'Other Person']);

        IssuedTicket::factory()->create([
            'participant_id' => $ownHolder->id,
            'attendees' => [['name' => 'Own Person', 'relation' => null]],
        ]);
        IssuedTicket::factory()->create([
            'participant_id' => $otherHolder->id,
            'attendees' => [['name' => 'Other Person', 'relation' => null]],
        ]);

        $response = $this->actingAs($batchTreasurer)
            ->withSession(['active_duty' => Duty::BatchTreasurer->value])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee('data-attendance-expected="1"', false);
    }

    #[Test]
    public function when_a_ticket_is_deactivated_then_its_people_are_left_out_of_the_attendance_counts(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $activeHolder = Participant::factory()->create(['name' => 'Active Person']);
        $deactivatedHolder = Participant::factory()->create(['name' => 'Deactivated Person']);

        IssuedTicket::factory()->create([
            'participant_id' => $activeHolder->id,
            'attendees' => [['name' => 'Active Person', 'relation' => null]],
        ]);
        IssuedTicket::factory()->deactivated()->create([
            'participant_id' => $deactivatedHolder->id,
            'attendees' => [['name' => 'Deactivated Person', 'relation' => null]],
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee('data-attendance-expected="1"', false);
    }

    #[Test]
    public function when_one_person_is_covered_by_several_tickets_then_they_are_counted_once(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $holder = Participant::factory()->create(['name' => 'A Person']);

        IssuedTicket::factory()->count(2)->create([
            'participant_id' => $holder->id,
            'attendees' => [['name' => 'A Person', 'relation' => null]],
        ]);

        $response = $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.tickets.index'));

        $response->assertOk();
        $response->assertSee('data-attendance-expected="1"', false);
    }

    private function ticketForBatch(Batch $batch, string $ticketNumber): IssuedTicket
    {
        $participant = Participant::factory()->create(['batch_id' => $batch->id]);

        return IssuedTicket::factory()->create([
            'participant_id' => $participant->id,
            'ticket_number' => $ticketNumber,
        ]);
    }
}
