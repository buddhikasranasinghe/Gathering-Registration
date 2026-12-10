<?php

declare(strict_types=1);

namespace App\Identity\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Identity\IO\Http\Requests\SwitchDutyRequest;
use Illuminate\Http\RedirectResponse;

class SwitchDutyController extends Controller
{
    /**
     * Switch the signed-in user into one of their duties, or back to the
     * default account view.
     */
    public function __invoke(SwitchDutyRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($request->string('duty')->toString() === Duty::DEFAULT_VALUE) {
            $request->session()->put('active_duty', Duty::DEFAULT_VALUE);

            return redirect()
                ->route('home')
                ->with('status', 'You are back to the default view.');
        }

        $duty = Duty::from($request->string('duty')->toString());

        $request->session()->put('active_duty', $duty->value);

        return redirect()
            ->to($this->landingUrl($user, $duty))
            ->with('status', 'You are now acting as '.$user->dutyLabel($duty).'.');
    }

    private function landingUrl(User $user, Duty $duty): string
    {
        return match ($duty) {
            Duty::MainTreasurer => route('treasury.index'),
            Duty::BatchTreasurer => $user->batch_id !== null
                ? route('treasury.batches.show', $user->batch_id)
                : route('participants.index'),
            Duty::Organiser => route('operations.activities.index'),
            Duty::Counter => route('allocations.counter.index'),
        };
    }
}
