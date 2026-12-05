<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\Participant;
use App\Participation\IO\Http\Requests\UpdateAttendanceRequest;
use App\Participation\UseCases\Requests\UpdateAttendanceRequest as UpdateAttendance;
use App\Participation\UseCases\UpdateAttendanceUseCase;
use Illuminate\Http\RedirectResponse;

class UpdateAttendanceController extends Controller
{
    public function __invoke(
        UpdateAttendanceRequest $request,
        Participant $participant,
        UpdateAttendanceUseCase $updateAttendance,
    ): RedirectResponse {
        $user = $request->user();

        $this->authorizeAccess($user, $participant);

        $updateAttendance->handle(new UpdateAttendance(
            participant: $participant,
            changedBy: $user,
            status: AttendanceStatus::from((string) $request->validated('attendance_status')),
        ));

        return back()->with('status', 'Attendance updated.');
    }

    private function authorizeAccess(User $user, Participant $participant): void
    {
        if ($user->activeIsBatchScoped() && $participant->batch_id !== $user->batch_id) {
            abort(404);
        }
    }
}
