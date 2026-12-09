<?php

declare(strict_types=1);

namespace App\Allocations\Services;

use App\Identity\Entities\User;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\TicketStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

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
}
