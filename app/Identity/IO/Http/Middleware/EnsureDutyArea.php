<?php

declare(strict_types=1);

namespace App\Identity\IO\Http\Middleware;

use App\Identity\Entities\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep the active duty inside its own area of the application.
 */
final class EnsureDutyArea
{
    public function handle(Request $request, Closure $next, string $area): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->canAccessArea($area)) {
            return $next($request);
        }

        if ($request->expectsJson() || ! $request->isMethod('GET')) {
            abort(403);
        }

        return redirect()
            ->route('home')
            ->withErrors(['duty' => 'Switch to a duty that can access that page.']);
    }
}
