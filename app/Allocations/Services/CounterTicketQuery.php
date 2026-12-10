<?php

declare(strict_types=1);

namespace App\Allocations\Services;

use App\Allocations\Entities\AllocationIssue;
use App\Allocations\Entities\AllocationType;
use App\Participation\Entities\IssuedTicket;

final class CounterTicketQuery
{
    /**
     * Ticket details together with the allocation rows the counter can issue.
     *
     * @return array{
     *     ticket: IssuedTicket,
     *     attendeeCount: int,
     *     rows: array<int, array{allocationType: AllocationType, entitlement: int, issued: int, remaining: int}>
     * }|null
     */
    public function find(string $ticketNumber): ?array
    {
        $ticketNumber = $this->normalize($ticketNumber);

        if ($ticketNumber === '') {
            return null;
        }

        $ticket = IssuedTicket::query()
            ->with(['participant:id,name,batch_id', 'participant.batch:id,name'])
            ->where('ticket_number', $ticketNumber)
            ->first();

        if ($ticket === null) {
            return null;
        }

        $attendeeCount = count($ticket->attendees ?? []);

        $issued = AllocationIssue::query()
            ->where('issued_ticket_id', $ticket->getKey())
            ->pluck('quantity', 'allocation_type_id');

        $rows = AllocationType::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(function (AllocationType $allocationType) use ($attendeeCount, $issued): array {
                $entitlement = $allocationType->entitlementFor($attendeeCount);
                $issuedQuantity = (int) ($issued[$allocationType->getKey()] ?? 0);

                return [
                    'allocationType' => $allocationType,
                    'entitlement' => $entitlement,
                    'issued' => $issuedQuantity,
                    'remaining' => max(0, $entitlement - $issuedQuantity),
                ];
            })
            ->all();

        return [
            'ticket' => $ticket,
            'attendeeCount' => $attendeeCount,
            'rows' => $rows,
        ];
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
