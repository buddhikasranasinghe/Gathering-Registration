<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Batch;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantImportRun;
use App\Participation\Entities\ParticipantProgressStatus;
use App\Participation\Services\TicketEligibilityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class ParticipantController extends Controller
{
    public function __construct(private TicketEligibilityService $ticketEligibility) {}

    /**
     * Show the participant roster and spreadsheet import history.
     */
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $filters = $this->filters($request);
        $runs = ParticipantImportRun::query()
            ->with('requestedBy:id,name')
            ->latest('id')
            ->limit(20)
            ->get();
        $showImportPanel = (bool) $request->session()->get('showImportPanel', false)
            || $request->session()->has('errors');

        $participants = $this->participants($filters, $user);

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
            'stats' => $this->rosterStats($user),
            'canImport' => $user->activeCanViewAdmin(),
            'canFilterByBatch' => ! $user->activeIsBatchScoped(),
            'hasAssignedBatch' => ! $user->activeIsBatchScoped() || $user->batch_id !== null,
        ]);
    }

    /**
     * @return array{search: string, batchId: ?int, attendance: ?AttendanceStatus, status: ?ParticipantProgressStatus}
     */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search', '')),
            'batchId' => $request->integer('batch_id') ?: null,
            'attendance' => AttendanceStatus::tryFrom($request->string('attendance')->toString()),
            'status' => ParticipantProgressStatus::tryFrom($request->string('status')->toString()),
        ];
    }

    /**
     * @param  array{search: string, batchId: ?int, attendance: ?AttendanceStatus, status: ?ParticipantProgressStatus}  $filters
     * @return LengthAwarePaginator<int, Participant>
     */
    private function participants(array $filters, User $user): LengthAwarePaginator
    {
        $query = $this->participantsFor($user)
            ->with([
                'batch:id,name',
                'relatedParticipants:id,primary_participant_id,name,relation,attendance_status,archived_at',
                'relatedParticipants.payments:id,participant_id,amount',
                'payments:id,participant_id,amount',
                'issuedTickets:id,participant_id,status',
            ])
            ->whereNull('archived_at')
            ->whereNull('primary_participant_id');

        if (! $user->activeIsBatchScoped() && $filters['batchId'] !== null) {
            $query->where('batch_id', $filters['batchId']);
        }

        if ($filters['attendance'] !== null) {
            $status = $filters['attendance'];

            if ($status === AttendanceStatus::NotAttending) {
                $query->where('attendance_status', $status->value)
                    ->whereDoesntHave('relatedParticipants', fn (Builder $relation): Builder => $relation
                        ->whereIn('attendance_status', [
                            AttendanceStatus::Attending->value,
                            AttendanceStatus::Tentative->value,
                        ])
                        ->whereNull('archived_at'));
            } else {
                $query->where(function (Builder $query) use ($status): void {
                    $query->where('attendance_status', $status->value)
                        ->orWhereHas('relatedParticipants', fn (Builder $relation): Builder => $relation
                            ->where('attendance_status', $status->value)
                            ->whereNull('archived_at'));
                });
            }
        }

        $this->applyStatusFilter($query, $filters['status']);

        if ($filters['search'] !== '') {
            $search = '%'.$filters['search'].'%';

            $query->where(function ($query) use ($search): void {
                $query->whereLike('name', $search)
                    ->orWhereLike('call_name', $search)
                    ->orWhereLike('phone', $search)
                    ->orWhereLike('nic', $search)
                    ->orWhereLike('email', $search)
                    ->orWhereHas('relatedParticipants', fn (Builder $relation): Builder => $relation
                        ->whereLike('name', $search)
                        ->whereNull('archived_at'));
            });
        }

        return $query
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();
    }

    private function applyStatusFilter(Builder $query, ?ParticipantProgressStatus $status): void
    {
        if ($status === null) {
            return;
        }

        $query->whereRaw($this->progressStatusCondition($status));
    }

    private function progressStatusCondition(ParticipantProgressStatus $status): string
    {
        $activeTicket = $this->activeTicketCondition();
        $householdPaid = $this->householdPaidExpression();
        $requiredAmount = $this->requiredAmountExpression();

        return match ($status) {
            ParticipantProgressStatus::TicketIssued => $activeTicket,
            ParticipantProgressStatus::NotPaid => "NOT {$activeTicket} AND {$householdPaid} <= 0",
            ParticipantProgressStatus::PaymentIncomplete => "NOT {$activeTicket} AND {$householdPaid} > 0 AND {$householdPaid} < {$requiredAmount}",
            ParticipantProgressStatus::PaymentComplete => "NOT {$activeTicket} AND {$householdPaid} >= {$requiredAmount} AND ({$requiredAmount} > 0 OR {$householdPaid} > 0)",
        };
    }

    /**
     * @return array{willing: int, confirmed: int, tentative: int}
     */
    private function rosterStats(User $user): array
    {
        $people = $this->participantsFor($user)->whereNull('archived_at');
        $attending = AttendanceStatus::Attending->value;
        $tentative = AttendanceStatus::Tentative->value;

        $activeTicket = $this->activeTicketCondition();
        $householdPaid = $this->householdPaidExpression();
        $requiredAmount = $this->requiredAmountExpression();
        $confirmedCondition = "(({$activeTicket}) OR (NOT {$activeTicket} AND {$householdPaid} >= {$requiredAmount} AND ({$requiredAmount} > 0 OR {$householdPaid} > 0)))";

        return [
            'willing' => (clone $people)->where('attendance_status', $attending)->count(),
            'confirmed' => (clone $people)
                ->where('attendance_status', $attending)
                ->whereRaw($confirmedCondition)
                ->count(),
            'tentative' => (clone $people)->where('attendance_status', $tentative)->count(),
        ];
    }

    private function householdIdExpression(): string
    {
        return 'COALESCE(participants.primary_participant_id, participants.id)';
    }

    private function activeTicketCondition(): string
    {
        $household = $this->householdIdExpression();

        return "EXISTS (SELECT 1 FROM issued_tickets WHERE issued_tickets.participant_id = {$household} AND issued_tickets.status = 'active')";
    }

    private function householdPaidExpression(): string
    {
        $household = $this->householdIdExpression();

        return "COALESCE((SELECT SUM(payments.amount) FROM payments WHERE payments.participant_id = {$household} OR payments.participant_id IN (SELECT relations.id FROM participants AS relations WHERE relations.primary_participant_id = {$household} AND relations.archived_at IS NULL)), 0)";
    }

    private function requiredAmountExpression(): string
    {
        $adultPrice = number_format((float) config('tickets.price_per_person'), 2, '.', '');
        $childPrice = number_format((float) config('tickets.price_per_child'), 2, '.', '');
        $attending = AttendanceStatus::Attending->value;
        $notAttending = AttendanceStatus::NotAttending->value;
        $household = $this->householdIdExpression();
        $primaryAttendance = "COALESCE((SELECT primary_person.attendance_status FROM participants AS primary_person WHERE primary_person.id = {$household}), '{$notAttending}')";

        return "(CASE WHEN {$primaryAttendance} = '{$attending}' THEN {$adultPrice} ELSE 0 END) + COALESCE((SELECT SUM(CASE WHEN relations.relation = 'child' THEN {$childPrice} ELSE {$adultPrice} END) FROM participants AS relations WHERE relations.primary_participant_id = {$household} AND relations.attendance_status = '{$attending}' AND relations.archived_at IS NULL), 0)";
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

    private function participantsFor(User $user): Builder
    {
        $query = Participant::query();

        if (! $user->activeIsBatchScoped()) {
            return $query;
        }

        if ($user->batch_id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('batch_id', $user->batch_id);
    }
}
