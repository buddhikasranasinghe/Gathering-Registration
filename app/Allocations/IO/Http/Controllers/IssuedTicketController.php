<?php

declare(strict_types=1);

namespace App\Allocations\IO\Http\Controllers;

use App\Allocations\Services\IssuedTicketQuery;
use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IssuedTicketController extends Controller
{
    public function index(Request $request, IssuedTicketQuery $tickets): View
    {
        /** @var User $user */
        $user = $request->user();

        $filters = $tickets->filters($request);
        $ticketsPage = $tickets->tickets($user, $filters);
        $allocationTypes = $tickets->allocationTypes();

        return view('allocations.tickets.index', [
            'tickets' => $ticketsPage,
            'allocationTypes' => $allocationTypes,
            'issuesByTicket' => $tickets->issuesByTicket($ticketsPage, $allocationTypes),
            'attendance' => $tickets->attendanceSummary($user),
            'filters' => $filters,
        ]);
    }
}
