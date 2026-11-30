<?php

declare(strict_types=1);

namespace App\Identity\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Identity\Exceptions\ImpersonationNotAllowedException;
use App\Identity\Services\ImpersonationManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    /**
     * Sign in as the selected user while remembering the Super Admin.
     */
    public function store(
        Request $request,
        User $user,
        ImpersonationManager $impersonation,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $impersonation->start($actor, $user);
        } catch (ImpersonationNotAllowedException $exception) {
            return back()->withErrors(['impersonation' => $exception->getMessage()]);
        }

        return redirect()
            ->route('home')
            ->with('status', 'You are now impersonating '.$user->name.'.');
    }

    /**
     * Return to the original Super Admin account.
     */
    public function destroy(ImpersonationManager $impersonation): RedirectResponse
    {
        if (! $impersonation->isActive()) {
            return redirect()
                ->route('home')
                ->withErrors(['impersonation' => 'You are not impersonating anyone.']);
        }

        if ($impersonation->stop() === null) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Your session ended because the original account is no longer available.']);
        }

        return redirect()
            ->route('users.index')
            ->with('status', 'You have returned to your account.');
    }
}
