<?php

declare(strict_types=1);

namespace App\Identity\IO\Http\Middleware;

use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve the duty the signed-in user is currently acting as.
 *
 * A missing session value falls back to the account's primary duty so older
 * sessions keep working. The explicit "default view" sentinel keeps the
 * account-level view active.
 */
final class ResolveActiveDuty
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            $stored = $request->session()->get('active_duty');

            if (! is_string($stored)) {
                $user->setActiveDuty($user->primaryDuty());
            } elseif ($stored === Duty::DEFAULT_VALUE) {
                $user->setActiveDuty(null);
            } else {
                $duty = Duty::tryFrom($stored);

                $user->setActiveDuty(
                    $duty !== null && in_array($duty, $user->availableDuties(), true)
                        ? $duty
                        : $user->primaryDuty(),
                );
            }
        }

        return $next($request);
    }
}
