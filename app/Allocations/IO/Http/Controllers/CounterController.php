<?php

declare(strict_types=1);

namespace App\Allocations\IO\Http\Controllers;

use App\Allocations\IO\Http\Requests\MarkAttendeeAttendanceRequest;
use App\Allocations\IO\Http\Requests\SaveAttendeeEmailRequest;
use App\Allocations\IO\Http\Requests\StoreAllocationIssueRequest;
use App\Allocations\Services\CounterTicketQuery;
use App\Allocations\Services\IssuedTicketQuery;
use App\Allocations\UseCases\IssueAllocationUseCase;
use App\Allocations\UseCases\Requests\IssueAllocationRequest;
use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Participation\Entities\Participant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CounterController extends Controller
{
    public function index(Request $request, CounterTicketQuery $tickets, IssuedTicketQuery $attendance): View
    {
        /** @var User $user */
        $user = $request->user();
        $ticketNumber = trim((string) $request->query('ticket', ''));

        return view('allocations.counter.index', [
            'ticketNumber' => $ticketNumber,
            'details' => $tickets->find($ticketNumber),
            'attendance' => $attendance->attendanceSummary($user),
        ]);
    }

    public function store(StoreAllocationIssueRequest $request, IssueAllocationUseCase $issueAllocation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $ticketNumber = $request->string('ticket_number')->toString();

        $issued = $issueAllocation->handle(new IssueAllocationRequest(
            ticketNumber: $ticketNumber,
            allocationTypeId: $request->integer('allocation_type_id') ?: null,
            quantity: $request->integer('quantity'),
            all: $request->boolean('all'),
            issuedBy: $user,
        ));

        return redirect()
            ->route('allocations.counter.index', ['ticket' => $ticketNumber])
            ->with('status', $issued.' allocation '.($issued === 1 ? 'unit' : 'units').' issued.');
    }

    public function storeEmail(SaveAttendeeEmailRequest $request, Participant $participant): RedirectResponse
    {
        $marking = $participant->attended_at === null;

        $participant->forceFill([
            'email' => $request->string('email')->toString(),
            'attended_at' => $marking ? now() : $participant->attended_at,
            'attended_marked_by' => $marking ? $request->user()?->getKey() : $participant->attended_marked_by,
        ])->save();

        return $this->backToTicket(
            $request,
            $marking
                ? 'Email saved and '.$participant->name.' marked as arrived.'
                : 'Email saved for '.$participant->name.'.',
        );
    }

    public function toggleAttendance(MarkAttendeeAttendanceRequest $request, Participant $participant): RedirectResponse
    {
        $marking = $participant->attended_at === null;

        $participant->forceFill([
            'attended_at' => $marking ? now() : null,
            'attended_marked_by' => $marking ? $request->user()?->getKey() : null,
        ])->save();

        return $this->backToTicket(
            $request,
            $marking ? $participant->name.' marked as arrived.' : 'Arrival mark removed for '.$participant->name.'.',
        );
    }

    private function backToTicket(Request $request, string $status): RedirectResponse
    {
        return redirect()
            ->route('allocations.counter.index', ['ticket' => $request->string('ticket_number')->toString()])
            ->with('status', $status);
    }
}
