<?php

declare(strict_types=1);

namespace App\Allocations\Services;

use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class TicketAttendeeResolver
{
    /**
     * The people printed on a ticket, matched to their participant records.
     *
     * The snapshot only stores names, so relations are matched by name within
     * the ticket holder's household.
     *
     * @return array<int, array{name: string, relation: ?string, participant: ?Participant}>
     */
    public function resolve(IssuedTicket $ticket): array
    {
        $attendees = $ticket->attendees ?? [];
        $holder = $ticket->participant;

        if ($holder === null) {
            return array_map(fn (array $attendee): array => [
                'name' => (string) ($attendee['name'] ?? ''),
                'relation' => $attendee['relation'] ?? null,
                'participant' => null,
            ], $attendees);
        }

        $rootId = $holder->primary_participant_id ?? $holder->getKey();

        $byName = Participant::query()
            ->where(function (Builder $query) use ($rootId): void {
                $query->whereKey($rootId)->orWhere('primary_participant_id', $rootId);
            })
            ->get()
            ->keyBy(fn (Participant $participant): string => $this->nameKey((string) $participant->name));

        return array_map(fn (array $attendee): array => [
            'name' => (string) ($attendee['name'] ?? ''),
            'relation' => $attendee['relation'] ?? null,
            'participant' => $byName->get($this->nameKey((string) ($attendee['name'] ?? ''))),
        ], $attendees);
    }

    /**
     * People on the ticket who have already been marked as arrived.
     */
    public function markedCount(IssuedTicket $ticket): int
    {
        return collect($this->resolve($ticket))
            ->filter(fn (array $attendee): bool => $attendee['participant']?->attended_at !== null)
            ->count();
    }

    private function nameKey(string $name): string
    {
        return Str::lower(Str::squish($name));
    }
}
