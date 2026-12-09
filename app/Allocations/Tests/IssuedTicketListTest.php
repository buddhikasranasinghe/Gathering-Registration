<?php

declare(strict_types=1);

namespace App\Allocations\Tests;

use App\Allocations\Entities\AllocationType;
use App\Foundation\Tests\TestCase;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Participation\Entities\Batch;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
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
    public function when_a_ticket_is_listed_then_allocation_types_are_not_shown_in_the_table(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        AllocationType::factory()->create(['name' => 'Morning Snack', 'per_attendee_quantity' => 2]);

        IssuedTicket::factory()->create([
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
        $response->assertDontSee('Morning Snack');
        $response->assertDontSee('per attendee');
        $response->assertDontSee('data-entitlement', false);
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
