<?php

declare(strict_types=1);

namespace App\Allocations\Services;

use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Batch;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
use App\Participation\Entities\TicketStatus;
use Illuminate\Database\Eloquent\Builder;

final class AllocationOverviewQuery
{
    /**
     * @var array{
     *     rows: array<int, array{batchId: ?int, name: string, people: int, tickets: int, issuedPeople: int}>,
     *     coveredPeople: int,
     *     activeTickets: int,
     *     issuedPeople: int
     * }|null
     */
    private ?array $breakdown = null;

    /**
     * Attending people covered by active tickets, grouped by batch.
     *
     * Only households holding an active ticket are counted, and within those
     * households only people who are currently attending and not archived.
     *
     * @return array{
     *     rows: array<int, array{batchId: ?int, name: string, people: int, tickets: int, issuedPeople: int}>,
     *     coveredPeople: int,
     *     activeTickets: int,
     *     issuedPeople: int
     * }
     */
    public function batchBreakdown(): array
    {
        if ($this->breakdown !== null) {
            return $this->breakdown;
        }

        $tickets = IssuedTicket::query()
            ->where('status', TicketStatus::Active)
            ->with('participant:id,batch_id,primary_participant_id')
            ->get(['id', 'participant_id']);

        $householdIds = $tickets
            ->map(fn (IssuedTicket $ticket): ?int => $ticket->participant === null
                ? null
                : ($ticket->participant->primary_participant_id ?? $ticket->participant->id))
            ->filter()
            ->unique()
            ->values();

        $covered = $householdIds->isEmpty() ? collect() : Participant::query()
            ->whereNull('archived_at')
            ->where('attendance_status', AttendanceStatus::Attending->value)
            ->where(function (Builder $query) use ($householdIds): void {
                $query->whereIn('id', $householdIds)
                    ->orWhereIn('primary_participant_id', $householdIds);
            })
            ->get(['id', 'batch_id']);

        $groups = [];

        foreach ($covered as $person) {
            $key = $person->batch_id === null ? 'unassigned' : (string) $person->batch_id;
            $groups[$key]['people'] = ($groups[$key]['people'] ?? 0) + 1;
        }

        foreach ($tickets as $ticket) {
            $batchId = $ticket->participant?->batch_id;
            $key = $batchId === null ? 'unassigned' : (string) $batchId;
            $groups[$key]['tickets'] = ($groups[$key]['tickets'] ?? 0) + 1;
        }

        $batchIds = array_values(array_filter(
            array_keys($groups),
            fn (string $key): bool => $key !== 'unassigned',
        ));

        $rows = Batch::query()
            ->whereIn('id', $batchIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Batch $batch): array => [
                'batchId' => $batch->id,
                'name' => $batch->name,
                'people' => $groups[(string) $batch->id]['people'] ?? 0,
                'tickets' => $groups[(string) $batch->id]['tickets'] ?? 0,
                'issuedPeople' => 0,
            ])
            ->all();

        if (isset($groups['unassigned'])) {
            $rows[] = [
                'batchId' => null,
                'name' => 'Unassigned',
                'people' => $groups['unassigned']['people'] ?? 0,
                'tickets' => $groups['unassigned']['tickets'] ?? 0,
                'issuedPeople' => 0,
            ];
        }

        return $this->breakdown = [
            'rows' => $rows,
            'coveredPeople' => $covered->count(),
            'activeTickets' => $tickets->count(),
            // No handout records exist yet, so nothing has been issued at the counter.
            'issuedPeople' => array_sum(array_column($rows, 'issuedPeople')),
        ];
    }
}
