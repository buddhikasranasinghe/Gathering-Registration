<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Operations\Entities\Activity;
use App\Operations\IO\Http\Requests\AssignOrganisersRequest;
use App\Operations\UseCases\AssignActivityOrganisersUseCase;
use App\Operations\UseCases\Requests\AssignActivityOrganisersRequest as AssignOrganisers;
use Illuminate\Http\RedirectResponse;

class ActivityOrganiserController extends Controller
{
    public function update(
        AssignOrganisersRequest $request,
        Activity $activity,
        AssignActivityOrganisersUseCase $assignOrganisers,
    ): RedirectResponse {
        $assignOrganisers->handle(new AssignOrganisers(
            activity: $activity,
            organiserIds: array_map('intval', $request->input('organiser_ids', [])),
            assignedBy: $request->user()->getKey(),
        ));

        return redirect()
            ->route('operations.activities.show', $activity)
            ->with('status', 'Organisers were updated.');
    }
}
