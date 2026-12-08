<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Participation\Entities\Batch;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantImportRun;
use App\Participation\Services\ParticipantRosterQuery;
use App\Participation\Services\TicketEligibilityService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ParticipantController extends Controller
{
    public function __construct(private TicketEligibilityService $ticketEligibility) {}

    /**
     * Show the participant roster and spreadsheet import history.
     */
    public function __invoke(Request $request, ParticipantRosterQuery $roster): View
    {
        /** @var User $user */
        $user = $request->user();

        $filters = $roster->filters($request);
        $runs = ParticipantImportRun::query()
            ->with('requestedBy:id,name')
            ->latest('id')
            ->limit(20)
            ->get();
        $showImportPanel = (bool) $request->session()->get('showImportPanel', false)
            || $request->session()->has('errors');

        $participants = $roster->query($user, $filters)
            ->with([
                'batch:id,name',
                'relatedParticipants:id,primary_participant_id,name,relation,attendance_status,archived_at',
                'relatedParticipants.payments:id,participant_id,amount',
                'payments:id,participant_id,amount',
                'issuedTickets:id,participant_id,status',
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $progressStatuses = $participants->getCollection()
            ->mapWithKeys(fn (Participant $participant): array => [
                $participant->getKey() => $this->ticketEligibility->progressStatus($participant),
            ])
            ->all();

        return view('participants.index', [
            'participants' => $participants,
            'progressStatuses' => $progressStatuses,
            'filters' => $filters,
            'batches' => $this->batches($user),
            'runs' => $runs,
            'showImportPanel' => $showImportPanel,
            'stats' => $roster->stats($user),
            'canImport' => $user->activeCanViewAdmin(),
            'canExport' => $user->activeCanViewAdmin(),
            'canFilterByBatch' => ! $user->activeIsBatchScoped(),
            'hasAssignedBatch' => ! $user->activeIsBatchScoped() || $user->batch_id !== null,
        ]);
    }

    /**
     * @return array<int, Batch>
     */
    private function batches(User $user): array
    {
        $query = Batch::query()
            ->orderBy('name')
            ->orderBy('id');

        if ($user->activeIsBatchScoped()) {
            $query->whereKey($user->batch_id);
        }

        return $query->get()->all();
    }
}
