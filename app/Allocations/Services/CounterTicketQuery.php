<?php

declare(strict_types=1);

namespace App\Allocations\Services;

use App\Allocations\Entities\AllocationIssue;
use App\Allocations\Entities\AllocationType;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;

final class CounterTicketQuery
{
    public function __construct(private TicketAttendeeResolver $attendeeResolver) {}

    /**
     * Ticket details together with the people it covers and the allocation
     * rows the counter can issue.
     *
     * @return array{
     *     ticket: IssuedTicket,
     *     attendeeCount: int,
     *     markedCount: int,
     *     attendees: array<int, array{name: string, relation: ?string, participant: ?Participant, campus: bool, email: ?string, attended: bool}>,
     *     rows: array<int, array{allocationType: AllocationType, entitlement: int, ticketEntitlement: int, issued: int, remaining: int}>
     * }|null
     */
    public function find(string $ticketNumber): ?array
    {
        $ticketNumber = $this->normalize($ticketNumber);

        if ($ticketNumber === '') {
            return null;
        }

        $ticket = IssuedTicket::query()
            ->with([
                'participant:id,name,batch_id,primary_participant_id,campus_member',
                'participant.batch:id,name',
            ])
            ->where('ticket_number', $ticketNumber)
            ->first();

        if ($ticket === null) {
            return null;
        }

        $holder = $ticket->participant;

        $attendees = array_map(function (array $attendee) use ($holder): array {
            $participant = $attendee['participant'];

            $campus = match (true) {
                $participant === null => false,
                $holder !== null && $participant->is($holder) => true,
                default => $participant->campus_member ?? true,
            };

            return [
                ...$attendee,
                'campus' => $campus,
                'email' => $participant?->email,
                'attended' => $participant?->attended_at !== null,
            ];
        }, $this->attendeeResolver->resolve($ticket));

        $attendeeCount = count($attendees);
        $markedCount = count(array_filter($attendees, fn (array $attendee): bool => $attendee['attended']));

        $issued = AllocationIssue::query()
            ->where('issued_ticket_id', $ticket->getKey())
            ->pluck('quantity', 'allocation_type_id');

        $rows = AllocationType::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(function (AllocationType $allocationType) use ($attendeeCount, $markedCount, $issued): array {
                $entitlement = $allocationType->entitlementFor($markedCount);
                $issuedQuantity = (int) ($issued[$allocationType->getKey()] ?? 0);

                return [
                    'allocationType' => $allocationType,
                    'entitlement' => $entitlement,
                    'ticketEntitlement' => $allocationType->entitlementFor($attendeeCount),
                    'issued' => $issuedQuantity,
                    'remaining' => max(0, $entitlement - $issuedQuantity),
                ];
            })
            ->all();

        return [
            'ticket' => $ticket,
            'attendeeCount' => $attendeeCount,
            'markedCount' => $markedCount,
            'attendees' => $attendees,
            'rows' => $rows,
        ];
    }

    /**
     * Whether the participant is the ticket holder or someone in their household.
     */
    public function attendeeBelongsToTicket(IssuedTicket $ticket, Participant $participant): bool
    {
        $holder = $ticket->participant;

        if ($holder === null) {
            return false;
        }

        $rootId = $holder->primary_participant_id ?? $holder->getKey();

        return $participant->getKey() === $rootId
            || $participant->primary_participant_id === $rootId;
    }

    /**
     * Accept either a ticket number or the signed verification URL encoded in
     * the ticket QR code.
     */
    private function normalize(string $value): string
    {
        $value = trim($value);

        if (preg_match('~/tickets/([^/?#]+)/verify~', $value, $matches) === 1) {
            return urldecode($matches[1]);
        }

        return $value;
    }
}
