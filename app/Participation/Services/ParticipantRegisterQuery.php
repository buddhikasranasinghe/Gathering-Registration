<?php

declare(strict_types=1);

namespace App\Participation\Services;

use App\Participation\Entities\Participant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Loads participants as family groups for the attendance register report.
 */
final class ParticipantRegisterQuery
{
    /**
     * Primary participants with their non-archived relations, ordered by name.
     *
     * @return Collection<int, Participant>
     */
    public function families(): Collection
    {
        return Participant::query()
            ->whereNull('archived_at')
            ->whereNull('primary_participant_id')
            ->with([
                'batch:id,name',
                'payments:id,participant_id,amount',
                'relatedParticipants' => fn (HasMany $query): HasMany => $query
                    ->whereNull('archived_at')
                    ->orderBy('id')
                    ->select(['id', 'primary_participant_id', 'name', 'batch_id', 'email', 'relation', 'attendance_status', 'archived_at']),
                'relatedParticipants.batch:id,name',
                'relatedParticipants.payments:id,participant_id,amount',
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Everything the household has paid: the primary participant and their non-archived relations.
     */
    public function householdPaid(Participant $participant): float
    {
        $relationPayments = $participant->relatedParticipants
            ->flatMap(fn (Participant $relation) => $relation->payments);

        return (float) $participant->payments->sum('amount')
            + (float) $relationPayments->sum('amount');
    }
}
