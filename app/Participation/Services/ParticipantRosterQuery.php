<?php

declare(strict_types=1);

namespace App\Participation\Services;

use App\Identity\Entities\User;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Batch;
use App\Participation\Entities\Participant;
use App\Participation\Entities\ParticipantProgressStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class ParticipantRosterQuery
{
    /**
     * @return array{search: string, batchId: ?int, attendance: ?AttendanceStatus, status: ?ParticipantProgressStatus}
     */
    public function filters(Request $request): array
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
     * @return Builder<Participant>
     */
    public function query(User $user, array $filters): Builder
    {
        $query = $this->forUser($user)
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

        return $query;
    }

    /**
     * Attendance and payment counts, grouped by batch.
     *
     * @return array{
     *     willing: int,
     *     confirmed: int,
     *     tentative: int,
     *     rows: array<int, array{batchId: ?int, name: string, willing: int, confirmed: int, tentative: int}>
     * }
     */
    public function stats(User $user): array
    {
        $people = $this->forUser($user)->whereNull('archived_at');
        $attending = AttendanceStatus::Attending->value;
        $tentative = AttendanceStatus::Tentative->value;

        $activeTicket = $this->activeTicketCondition();
        $householdPaid = $this->householdPaidExpression();
        $requiredAmount = $this->requiredAmountExpression();
        $confirmedCondition = "(({$activeTicket}) OR (NOT {$activeTicket} AND {$householdPaid} >= {$requiredAmount} AND ({$requiredAmount} > 0 OR {$householdPaid} > 0)))";

        $counts = (clone $people)
            ->select('batch_id')
            ->selectRaw('SUM(CASE WHEN attendance_status = ? THEN 1 ELSE 0 END) AS willing', [$attending])
            ->selectRaw('SUM(CASE WHEN attendance_status = ? AND '.$confirmedCondition.' THEN 1 ELSE 0 END) AS confirmed', [$attending])
            ->selectRaw('SUM(CASE WHEN attendance_status = ? THEN 1 ELSE 0 END) AS tentative', [$tentative])
            ->groupBy('batch_id')
            ->toBase()
            ->get();

        $groups = $counts->keyBy(fn (object $row): string => $row->batch_id === null ? 'unassigned' : (string) $row->batch_id);

        $rows = Batch::query()
            ->whereIn('id', $counts->pluck('batch_id')->filter()->unique()->values())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Batch $batch): array => $this->statsRow($batch->name, $batch->id, $groups->get((string) $batch->id)))
            ->all();

        if ($groups->has('unassigned')) {
            $rows[] = $this->statsRow('Unassigned', null, $groups->get('unassigned'));
        }

        return [
            'willing' => (int) $counts->sum(fn (object $row): int => (int) $row->willing),
            'confirmed' => (int) $counts->sum(fn (object $row): int => (int) $row->confirmed),
            'tentative' => (int) $counts->sum(fn (object $row): int => (int) $row->tentative),
            'rows' => $rows,
        ];
    }

    /**
     * @return Builder<Participant>
     */
    public function forUser(User $user): Builder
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

    /**
     * @return array{batchId: ?int, name: string, willing: int, confirmed: int, tentative: int}
     */
    private function statsRow(string $name, ?int $batchId, ?object $counts): array
    {
        return [
            'batchId' => $batchId,
            'name' => $name,
            'willing' => (int) ($counts->willing ?? 0),
            'confirmed' => (int) ($counts->confirmed ?? 0),
            'tentative' => (int) ($counts->tentative ?? 0),
        ];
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
}
