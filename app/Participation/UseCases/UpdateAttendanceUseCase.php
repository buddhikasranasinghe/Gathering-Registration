<?php

declare(strict_types=1);

namespace App\Participation\UseCases;

use App\Participation\Entities\AttendanceChange;
use App\Participation\UseCases\Requests\UpdateAttendanceRequest;
use Illuminate\Support\Facades\DB;

final class UpdateAttendanceUseCase
{
    public function handle(UpdateAttendanceRequest $request): ?AttendanceChange
    {
        return DB::transaction(function () use ($request): ?AttendanceChange {
            $participant = $request->participant;
            $statusFrom = $participant->attendanceStatus();

            $participant->fill([
                'attendance_status' => $request->status,
                'attendance_manually_set' => true,
            ])->save();

            if ($statusFrom === $request->status) {
                return null;
            }

            return AttendanceChange::query()->create([
                'participant_id' => $participant->getKey(),
                'participant_from' => $statusFrom->isAttending(),
                'participant_status_from' => $statusFrom,
                'participant_to' => $request->status->isAttending(),
                'participant_status_to' => $request->status,
                'changed_by' => $request->changedBy->getKey(),
            ]);
        });
    }
}
