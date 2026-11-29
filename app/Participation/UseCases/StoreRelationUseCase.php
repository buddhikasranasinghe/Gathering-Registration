<?php

declare(strict_types=1);

namespace App\Participation\UseCases;

use App\Participation\Entities\AttendanceChange;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Participant;
use App\Participation\UseCases\Requests\StoreRelationRequest;
use Illuminate\Support\Facades\DB;

final class StoreRelationUseCase
{
    public function handle(StoreRelationRequest $request): AttendanceChange
    {
        return DB::transaction(function () use ($request): AttendanceChange {
            $participant = $request->participant;
            $status = AttendanceStatus::Attending;

            $relation = Participant::query()->create([
                'name' => $request->name,
                'batch_id' => $participant->batch_id,
                'attendance_status' => $status,
                'attendance_manually_set' => true,
                'primary_participant_id' => $participant->getKey(),
                'relation' => $request->relation,
            ]);

            return AttendanceChange::query()->create([
                'participant_id' => $participant->getKey(),
                'participant_from' => $participant->attendanceStatus()->isAttending(),
                'participant_status_from' => $participant->attendanceStatus(),
                'participant_to' => $participant->attendanceStatus()->isAttending(),
                'participant_status_to' => $participant->attendanceStatus(),
                'relation_id' => $relation->getKey(),
                'relation_type' => $request->relation->value,
                'relation_name_to' => $relation->name,
                'relation_status_to' => $status,
                'relation_to' => $status->isAttending(),
                'changed_by' => $request->changedBy->getKey(),
            ]);
        });
    }
}
