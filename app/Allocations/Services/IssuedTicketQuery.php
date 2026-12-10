<?php

declare(strict_types=1);

namespace App\Allocations\Services;

use App\Allocations\Entities\AllocationIssue;
use App\Allocations\Entities\AllocationType;
use App\Identity\Entities\User;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\TicketStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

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
        $query = IssuedTicket::query()
            ->with(['participant:id,name,batch_id', 'participant.batch:id,name'])
            ->where('status', TicketStatus::Active)
            ->orderBy('ticket_number');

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

        if ($filters['search'] !== '') {
            $query->whereLike('ticket_number', '%'.$filters['search'].'%');
        }

        return $query->paginate(25)->withQueryString();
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
}
