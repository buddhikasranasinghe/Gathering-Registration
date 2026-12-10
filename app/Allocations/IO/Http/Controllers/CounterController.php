<?php

declare(strict_types=1);

namespace App\Allocations\IO\Http\Controllers;

use App\Allocations\IO\Http\Requests\StoreAllocationIssueRequest;
use App\Allocations\Services\CounterTicketQuery;
use App\Allocations\UseCases\IssueAllocationUseCase;
use App\Allocations\UseCases\Requests\IssueAllocationRequest;
use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CounterController extends Controller
{
    public function index(Request $request, CounterTicketQuery $tickets): View
    {
        $ticketNumber = trim((string) $request->query('ticket', ''));

        return view('allocations.counter.index', [
            'ticketNumber' => $ticketNumber,
            'details' => $tickets->find($ticketNumber),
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
}
