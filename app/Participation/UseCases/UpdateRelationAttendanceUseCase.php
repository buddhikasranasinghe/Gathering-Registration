<?php

declare(strict_types=1);

namespace App\Participation\UseCases;

use App\Participation\Entities\AttendanceChange;
use App\Participation\UseCases\Requests\UpdateRelationAttendanceRequest;
use Illuminate\Support\Facades\DB;

final class UpdateRelationAttendanceUseCase
{
    public function handle(UpdateRelationAttendanceRequest $request): ?AttendanceChange
    {
        return DB::transaction(function () use ($request): ?AttendanceChange {
            $relation = $request->relation;
            $statusFrom = $relation->attendanceStatus();
            $primaryStatus = $relation->primaryParticipant?->attendanceStatus() ?? $statusFrom;

            $relation->fill([
                'attendance_status' => $request->status,
                'attendance_manually_set' => true,
            ])->save();

            if ($statusFrom === $request->status) {
                return null;
            }

            return AttendanceChange::query()->create([
                'participant_id' => $relation->primary_participant_id,
                'participant_from' => $primaryStatus->isAttending(),
                'participant_status_from' => $primaryStatus,
                'participant_to' => $primaryStatus->isAttending(),
                'participant_status_to' => $primaryStatus,
                'relation_id' => $relation->getKey(),
                'relation_type' => $relation->relation?->value,
                'relation_name_from' => $relation->name,
                'relation_name_to' => $relation->name,
                'relation_from' => $statusFrom->isAttending(),
                'relation_status_from' => $statusFrom,
                'relation_to' => $request->status->isAttending(),
                'relation_status_to' => $request->status,
                'changed_by' => $request->changedBy->getKey(),
            ]);
        });
    }
}
