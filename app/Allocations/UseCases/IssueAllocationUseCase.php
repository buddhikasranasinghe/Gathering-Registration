<?php

declare(strict_types=1);

namespace App\Allocations\UseCases;

use App\Allocations\Entities\AllocationIssue;
use App\Allocations\Entities\AllocationType;
use App\Allocations\Services\TicketAttendeeResolver;
use App\Allocations\UseCases\Requests\IssueAllocationRequest;
use App\Participation\Entities\IssuedTicket;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class IssueAllocationUseCase
{
    public function __construct(private TicketAttendeeResolver $attendees) {}

    /**
     * Hand out allocation units for a ticket, blocking anything above the
     * entitlement of the people marked as arrived.
     *
     * @return int the number of units issued
     */
    public function handle(IssueAllocationRequest $request): int
    {
        return DB::transaction(function () use ($request): int {
            $ticket = IssuedTicket::query()
                ->with('participant')
                ->where('ticket_number', $request->ticketNumber)
                ->lockForUpdate()
                ->first();

            if ($ticket === null) {
                throw ValidationException::withMessages([
                    'ticket_number' => 'No ticket found for that number.',
                ]);
            }

            if (! $ticket->isActive()) {
                throw ValidationException::withMessages([
                    'ticket_number' => 'This ticket has been deactivated and cannot be issued.',
                ]);
            }

            $markedCount = $this->attendees->markedCount($ticket);

            if ($markedCount === 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Mark who came at the counter before issuing allocations.',
                ]);
            }

            $allocationTypes = AllocationType::query()
                ->where('is_active', true)
                ->when(
                    $request->allocationTypeId !== null,
                    fn ($query) => $query->whereKey($request->allocationTypeId),
                )
                ->orderBy('name')
                ->orderBy('id')
                ->get();

            if ($allocationTypes->isEmpty()) {
                throw ValidationException::withMessages([
                    'allocation_type_id' => 'Choose an active allocation type.',
                ]);
            }

            $issued = 0;

            foreach ($allocationTypes as $allocationType) {
                $entitlement = $allocationType->entitlementFor($markedCount);

                $issue = AllocationIssue::query()->firstOrNew([
                    'issued_ticket_id' => $ticket->getKey(),
                    'allocation_type_id' => $allocationType->getKey(),
                ]);

                $alreadyIssued = (int) ($issue->quantity ?? 0);
                $remaining = max(0, $entitlement - $alreadyIssued);
                $quantity = $request->all ? $remaining : $request->quantity;

                if ($quantity > $remaining) {
                    throw ValidationException::withMessages([
                        'quantity' => "Only {$remaining} of {$allocationType->name} can still be issued for this ticket.",
                    ]);
                }

                if ($quantity === 0) {
                    continue;
                }

                $issue->quantity = $alreadyIssued + $quantity;
                $issue->issued_by = $request->issuedBy->getKey();
                $issue->issued_by_name = $request->issuedBy->name;
                $issue->save();

                $issued += $quantity;
            }

            if ($issued === 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Everything this ticket is entitled to has already been issued.',
                ]);
            }

            return $issued;
        });
    }
}
