<?php

declare(strict_types=1);

namespace App\Allocations\Services;

use App\Allocations\Entities\AllocationIssue;
use App\Allocations\Entities\AllocationType;
use App\Identity\Entities\User;
use App\Participation\Entities\Batch;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
use App\Participation\Entities\TicketStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class IssuedTicketQuery
{
    /**
     * @return array{search: string}
     */
    public function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search', '')),
        ];
    }

    /**
     * @param  array{search: string}  $filters
     * @return LengthAwarePaginator<int, IssuedTicket>
     */
    public function tickets(User $user, array $filters): LengthAwarePaginator
    {
        $query = $this->queryFor($user)
            ->with(['participant:id,name,batch_id', 'participant.batch:id,name'])
            ->orderBy('ticket_number');

        if ($filters['search'] !== '') {
            $query->whereLike('ticket_number', '%'.$filters['search'].'%');
        }

        return $query->paginate(25)->withQueryString();
    }

    /**
     * Attending people covered by active tickets, and how many of them have arrived.
     *
     * Only people marked as Attending count; tentative and non-attending people
     * are left out even when a ticket covers them. A person covered by several
     * tickets is counted once. Rows group the same counts by the person's batch.
     *
     * @return array{
     *     expected: int,
     *     attended: int,
     *     pending: int,
     *     rows: array<int, array{
     *         batchId: ?int,
     *         name: string,
     *         expected: int,
     *         attended: int,
     *         pending: int,
     *         people: array<int, array{id: ?int, name: string, phone: ?string, arrived: bool}>
     *     }>
     * }
     */
    public function attendanceSummary(User $user): array
    {
        $people = [];

        $this->queryFor($user)
            ->with('participant:id,name,batch_id,primary_participant_id')
            ->chunkById(200, function (Collection $tickets) use (&$people): void {
                $rootIds = $tickets->pluck('participant')
                    ->filter()
                    ->map(fn (Participant $participant): int => $participant->primary_participant_id ?? $participant->getKey())
                    ->unique()
                    ->values();

                $households = Participant::query()
                    ->where(function (Builder $query) use ($rootIds): void {
                        $query->whereIn('id', $rootIds)->orWhereIn('primary_participant_id', $rootIds);
                    })
                    ->get(['id', 'name', 'phone', 'batch_id', 'primary_participant_id', 'attendance_status', 'attending', 'attended_at'])
                    ->groupBy(fn (Participant $participant): int => $participant->primary_participant_id ?? $participant->getKey());

                foreach ($tickets as $ticket) {
                    $holder = $ticket->participant;

                    if ($holder === null) {
                        continue;
                    }

                    $rootId = $holder->primary_participant_id ?? $holder->getKey();
                    $holderBatch = $this->batchKey($holder->batch_id);
                    $byName = $households->get($rootId, collect())
                        ->keyBy(fn (Participant $participant): string => $this->nameKey($participant->name));

                    foreach ($ticket->attendees ?? [] as $attendee) {
                        $name = $this->nameKey((string) ($attendee['name'] ?? ''));
                        $participant = $byName->get($name);

                        if ($participant === null) {
                            $people['unmatched:'.$rootId.':'.$name] ??= [
                                'id' => null,
                                'name' => (string) ($attendee['name'] ?? ''),
                                'phone' => null,
                                'batchKey' => $holderBatch,
                                'arrived' => false,
                            ];

                            continue;
                        }

                        if (! $participant->isAttending()) {
                            continue;
                        }

                        $key = $participant->getKey();
                        $people[$key] ??= [
                            'id' => $key,
                            'name' => $participant->name,
                            'phone' => $participant->phone,
                            'batchKey' => $this->batchKey($participant->batch_id),
                            'arrived' => false,
                        ];

                        if ($participant->attended_at !== null) {
                            $people[$key]['arrived'] = true;
                        }
                    }
                }
            });

        $groups = [];

        foreach ($people as $person) {
            $batchKey = $person['batchKey'];
            $groups[$batchKey]['expected'] = ($groups[$batchKey]['expected'] ?? 0) + 1;

            if ($person['arrived']) {
                $groups[$batchKey]['attended'] = ($groups[$batchKey]['attended'] ?? 0) + 1;
            }
        }

        $attended = count(array_filter($people, fn (array $person): bool => $person['arrived']));

        $batchIds = array_map('intval', array_values(array_filter(
            array_keys($groups),
            fn (int|string $key): bool => (string) $key !== 'unassigned',
        )));

        $rows = Batch::query()
            ->whereIn('id', $batchIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Batch $batch): array => $this->breakdownRow($batch->name, $batch->id, $groups[(string) $batch->id] ?? [], $people))
            ->all();

        if (isset($groups['unassigned'])) {
            $rows[] = $this->breakdownRow('Unassigned', null, $groups['unassigned'], $people);
        }

        return [
            'expected' => count($people),
            'attended' => $attended,
            'pending' => count($people) - $attended,
            'rows' => $rows,
        ];
    }

    /**
     * Every active allocation type, in the order they are shown.
     *
     * @return Collection<int, AllocationType>
     */
    public function allocationTypes(): Collection
    {
        return AllocationType::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Allocation issues for the tickets on this page, keyed by ticket id.
     *
     * Only issues for the given allocation types are returned so the detail
     * panel never shows a deactivated type.
     *
     * @param  LengthAwarePaginator<int, IssuedTicket>  $tickets
     * @param  Collection<int, AllocationType>  $allocationTypes
     * @return Collection<int, Collection<int, AllocationIssue>>
     */
    public function issuesByTicket(LengthAwarePaginator $tickets, Collection $allocationTypes): Collection
    {
        $ticketIds = $tickets->getCollection()->pluck('id');

        if ($ticketIds->isEmpty() || $allocationTypes->isEmpty()) {
            return collect();
        }

        return AllocationIssue::query()
            ->whereIn('issued_ticket_id', $ticketIds)
            ->whereIn('allocation_type_id', $allocationTypes->pluck('id'))
            ->get()
            ->groupBy('issued_ticket_id');
    }

    /**
     * Active tickets the user is allowed to see.
     *
     * @return Builder<IssuedTicket>
     */
    private function queryFor(User $user): Builder
    {
        $query = IssuedTicket::query()->where('status', TicketStatus::Active);

        if ($user->activeIsBatchScoped()) {
            if ($user->batch_id === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas(
                    'participant',
                    fn (Builder $participant): Builder => $participant->where('batch_id', $user->batch_id),
                );
            }
        }

        return $query;
    }

    private function nameKey(string $name): string
    {
        return Str::lower(Str::squish($name));
    }

    private function batchKey(?int $batchId): string
    {
        return $batchId === null ? 'unassigned' : (string) $batchId;
    }

    /**
     * @param  array{expected?: int, attended?: int}  $counts
     * @param  array<int|string, array{id: ?int, name: string, phone: ?string, batchKey: string, arrived: bool}>  $people
     * @return array{
     *     batchId: ?int,
     *     name: string,
     *     expected: int,
     *     attended: int,
     *     pending: int,
     *     people: array<int, array{id: ?int, name: string, phone: ?string, arrived: bool}>
     * }
     */
    private function breakdownRow(string $name, ?int $batchId, array $counts, array $people): array
    {
        $expected = $counts['expected'] ?? 0;
        $attended = $counts['attended'] ?? 0;
        $batchKey = $this->batchKey($batchId);

        return [
            'batchId' => $batchId,
            'name' => $name,
            'expected' => $expected,
            'attended' => $attended,
            'pending' => $expected - $attended,
            'people' => collect($people)
                ->filter(fn (array $person): bool => $person['batchKey'] === $batchKey)
                ->map(fn (array $person): array => [
                    'id' => $person['id'],
                    'name' => $person['name'],
                    'phone' => $person['phone'],
                    'arrived' => $person['arrived'],
                ])
                ->sortBy('name')
                ->values()
                ->all(),
        ];
    }
}
