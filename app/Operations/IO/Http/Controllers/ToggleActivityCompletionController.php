<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ToggleActivityCompletionController extends Controller
{
    public function __invoke(Request $request, Activity $activity): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->activeCanManageOperations(), 403);

        if ($activity->isCompleted()) {
            $activity->completed_at = null;
            $activity->completed_by = null;
            $status = $activity->name.' was marked as not completed.';
        } else {
            $activity->completed_at = now();
            $activity->completed_by = $user->getKey();
            $status = $activity->name.' was marked as completed.';
        }

        $activity->save();

        return redirect()
            ->route('operations.activities.show', $activity)
            ->with('status', $status);
    }
}
