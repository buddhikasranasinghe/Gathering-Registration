<?php

declare(strict_types=1);

namespace App\Allocations\IO\Http\Requests;

use App\Allocations\Services\CounterTicketQuery;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
use App\Participation\Entities\TicketStatus;

trait AuthorizesCounterAttendee
{
    public function authorize(): bool
    {
        $participant = $this->route('participant');

        if (! $participant instanceof Participant || ! $this->user()?->activeCanIssueAllocations()) {
            return false;
        }

        $ticket = IssuedTicket::query()
            ->where('ticket_number', (string) $this->input('ticket_number'))
            ->where('status', TicketStatus::Active)
            ->first();

        return $ticket !== null
            && app(CounterTicketQuery::class)->attendeeBelongsToTicket($ticket, $participant);
    }
}
