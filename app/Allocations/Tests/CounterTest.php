<?php

declare(strict_types=1);

namespace App\Allocations\Tests;

use App\Allocations\Entities\AllocationIssue;
use App\Allocations\Entities\AllocationType;
use App\Foundation\Tests\TestCase;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
use PHPUnit\Framework\Attributes\Test;

final class CounterTest extends TestCase
{
    #[Test]
    public function when_a_counter_user_acts_as_counter_then_the_counter_is_accessible(): void
    {
        $counter = User::factory()->counter()->create();

        $this->actingAs($counter)
            ->withSession(['active_duty' => Duty::Counter->value])
            ->get(route('allocations.counter.index'))
            ->assertOk()
            ->assertSee('Counter');
    }

    #[Test]
    public function when_a_super_admin_views_the_counter_then_it_is_accessible(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.counter.index'))
            ->assertOk();
    }

    #[Test]
    public function when_a_counter_user_is_in_the_default_view_then_the_counter_redirects_home(): void
    {
        $counter = User::factory()->counter()->create();

        $this->actingAs($counter)
            ->withSession(['active_duty' => Duty::DEFAULT_VALUE])
            ->get(route('allocations.counter.index'))
            ->assertRedirect(route('home'));
    }

    #[Test]
    public function when_a_main_treasurer_opens_the_counter_then_the_request_is_forbidden(): void
    {
        $mainTreasurer = User::factory()->mainTreasurer()->create();

        $this->actingAs($mainTreasurer)
            ->withSession(['active_duty' => Duty::MainTreasurer->value])
            ->get(route('allocations.counter.index'))
            ->assertForbidden();
    }

    #[Test]
    public function when_a_batch_treasurer_opens_the_counter_then_the_request_is_forbidden(): void
    {
        $batchTreasurer = User::factory()->admin()->create();

        $this->actingAs($batchTreasurer)
            ->withSession(['active_duty' => Duty::BatchTreasurer->value])
            ->get(route('allocations.counter.index'))
            ->assertForbidden();
    }

    #[Test]
    public function when_a_guest_opens_the_counter_then_the_request_redirects_to_login(): void
    {
        $this->get(route('allocations.counter.index'))
            ->assertRedirect(route('login'));
    }

    #[Test]
    public function when_a_ticket_number_is_scanned_then_its_details_and_allocation_rows_are_shown(): void
    {
        $this->actingAsCounter();

        $holder = Participant::factory()->create(['name' => 'Nimal Perera']);
        $ticket = IssuedTicket::factory()->create([
            'participant_id' => $holder->id,
            'ticket_number' => 'GATH-2026-00001',
            'attendees' => [
                ['name' => 'Nimal Perera', 'relation' => null],
                ['name' => 'Kamala Perera', 'relation' => 'spouse'],
            ],
        ]);
        $allocationType = AllocationType::factory()->create(['name' => 'Lunch', 'per_attendee_quantity' => 2]);

        $response = $this->get(route('allocations.counter.index', ['ticket' => $ticket->ticket_number]));

        $response->assertOk();
        $response->assertSee($ticket->ticket_number);
        $response->assertSee('Nimal Perera');
        $response->assertSee('Kamala Perera');
        $response->assertSee($allocationType->name);
        $response->assertSee('data-counter-entitlement="4"', false);
        $response->assertSee('data-counter-issued="0"', false);
        $response->assertSee('data-counter-remaining="4"', false);
    }

    #[Test]
    public function when_a_ticket_number_is_not_found_then_a_message_is_shown(): void
    {
        $this->actingAsCounter();

        $this->get(route('allocations.counter.index', ['ticket' => 'GATH-2026-99999']))
            ->assertOk()
            ->assertSee('No ticket found for');
    }

    #[Test]
    public function when_the_signed_verification_url_is_scanned_then_the_ticket_is_found(): void
    {
        $this->actingAsCounter();

        $ticket = IssuedTicket::factory()->create(['ticket_number' => 'GATH-2026-00007']);
        AllocationType::factory()->create();

        $url = 'https://gatheringregistrationapp.test/tickets/'.$ticket->ticket_number.'/verify?signature=abc';

        $this->get(route('allocations.counter.index', ['ticket' => $url]))
            ->assertOk()
            ->assertSee($ticket->ticket_number)
            ->assertDontSee('No ticket found for');
    }

    #[Test]
    public function when_the_counter_page_is_shown_then_the_camera_scan_dialog_is_available(): void
    {
        $this->actingAsCounter();

        $this->get(route('allocations.counter.index'))
            ->assertOk()
            ->assertSee('data-qr-open="qr-scan-dialog"', false)
            ->assertSee('data-qr-video', false);
    }

    #[Test]
    public function when_a_partial_quantity_is_issued_then_it_is_recorded_and_remaining_drops(): void
    {
        $counter = $this->actingAsCounter();

        $ticket = $this->ticketWithAttendees(2);
        $allocationType = AllocationType::factory()->create(['name' => 'Lunch', 'per_attendee_quantity' => 2]);

        $response = $this->post(route('allocations.counter.store'), [
            'ticket_number' => $ticket->ticket_number,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 3,
        ]);

        $response->assertRedirect(route('allocations.counter.index', ['ticket' => $ticket->ticket_number]));
        $response->assertSessionHas('status', '3 allocation units issued.');
        $this->assertDatabaseHas('allocation_issues', [
            'issued_ticket_id' => $ticket->id,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 3,
            'issued_by' => $counter->id,
            'issued_by_name' => $counter->name,
        ]);
    }

    #[Test]
    public function when_more_than_the_remaining_entitlement_is_requested_then_it_is_blocked(): void
    {
        $this->actingAsCounter();

        $ticket = $this->ticketWithAttendees(2);
        $allocationType = AllocationType::factory()->create(['name' => 'Lunch', 'per_attendee_quantity' => 2]);

        AllocationIssue::factory()->create([
            'issued_ticket_id' => $ticket->id,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 3,
        ]);

        $response = $this->post(route('allocations.counter.store'), [
            'ticket_number' => $ticket->ticket_number,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 2,
        ]);

        $response->assertSessionHasErrors([
            'quantity' => 'Only 1 of Lunch can still be issued for this ticket.',
        ]);
        $this->assertDatabaseHas('allocation_issues', [
            'issued_ticket_id' => $ticket->id,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 3,
        ]);
    }

    #[Test]
    public function when_the_same_allocation_is_issued_twice_then_the_quantities_accumulate(): void
    {
        $this->actingAsCounter();

        $ticket = $this->ticketWithAttendees(2);
        $allocationType = AllocationType::factory()->create(['per_attendee_quantity' => 2]);

        $this->post(route('allocations.counter.store'), [
            'ticket_number' => $ticket->ticket_number,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 1,
        ]);

        $this->post(route('allocations.counter.store'), [
            'ticket_number' => $ticket->ticket_number,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 2,
        ]);

        $this->assertDatabaseHas('allocation_issues', [
            'issued_ticket_id' => $ticket->id,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 3,
        ]);
        $this->assertSame(1, AllocationIssue::query()->count());
    }

    #[Test]
    public function when_everything_remaining_is_issued_then_all_active_types_are_filled(): void
    {
        $this->actingAsCounter();

        $ticket = $this->ticketWithAttendees(2);
        $lunch = AllocationType::factory()->create(['per_attendee_quantity' => 2]);
        $snack = AllocationType::factory()->create(['per_attendee_quantity' => 1]);
        AllocationType::factory()->inactive()->create(['per_attendee_quantity' => 5]);

        $response = $this->post(route('allocations.counter.store'), [
            'ticket_number' => $ticket->ticket_number,
            'all' => 1,
        ]);

        $response->assertSessionHas('status', '6 allocation units issued.');
        $this->assertDatabaseHas('allocation_issues', ['allocation_type_id' => $lunch->id, 'quantity' => 4]);
        $this->assertDatabaseHas('allocation_issues', ['allocation_type_id' => $snack->id, 'quantity' => 2]);
    }

    #[Test]
    public function when_everything_is_already_issued_then_issuing_all_again_is_blocked(): void
    {
        $this->actingAsCounter();

        $ticket = $this->ticketWithAttendees(1);
        $allocationType = AllocationType::factory()->create(['per_attendee_quantity' => 1]);

        AllocationIssue::factory()->create([
            'issued_ticket_id' => $ticket->id,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 1,
        ]);

        $response = $this->post(route('allocations.counter.store'), [
            'ticket_number' => $ticket->ticket_number,
            'all' => 1,
        ]);

        $response->assertSessionHasErrors([
            'quantity' => 'Everything this ticket is entitled to has already been issued.',
        ]);
    }

    #[Test]
    public function when_a_deactivated_ticket_is_scanned_then_nothing_can_be_issued(): void
    {
        $this->actingAsCounter();

        $ticket = IssuedTicket::factory()->deactivated()->create(['ticket_number' => 'GATH-2026-00002']);
        $allocationType = AllocationType::factory()->create();

        $response = $this->post(route('allocations.counter.store'), [
            'ticket_number' => $ticket->ticket_number,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 1,
        ]);

        $response->assertSessionHasErrors([
            'ticket_number' => 'This ticket has been deactivated and cannot be issued.',
        ]);
        $this->assertDatabaseCount('allocation_issues', 0);
    }

    #[Test]
    public function when_an_inactive_allocation_type_is_requested_then_it_is_rejected(): void
    {
        $this->actingAsCounter();

        $ticket = $this->ticketWithAttendees(1);
        $allocationType = AllocationType::factory()->inactive()->create();

        $response = $this->post(route('allocations.counter.store'), [
            'ticket_number' => $ticket->ticket_number,
            'allocation_type_id' => $allocationType->id,
            'quantity' => 1,
        ]);

        $response->assertSessionHasErrors([
            'allocation_type_id' => 'Choose an active allocation type.',
        ]);
        $this->assertDatabaseCount('allocation_issues', 0);
    }

    private function actingAsCounter(): User
    {
        $counter = User::factory()->counter()->create();

        $this->actingAs($counter)
            ->withSession(['active_duty' => Duty::Counter->value]);

        return $counter;
    }

    private function ticketWithAttendees(int $attendees): IssuedTicket
    {
        $participant = Participant::factory()->create();

        return IssuedTicket::factory()->create([
            'participant_id' => $participant->id,
            'attendees' => collect(range(1, $attendees))
                ->map(fn (int $index): array => ['name' => 'Attendee '.$index, 'relation' => $index === 1 ? null : 'spouse'])
                ->all(),
        ]);
    }
}
