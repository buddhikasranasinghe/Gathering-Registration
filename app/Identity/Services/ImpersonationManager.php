<?php

declare(strict_types=1);

namespace App\Identity\Services;

use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Identity\Exceptions\ImpersonationNotAllowedException;
use Illuminate\Support\Facades\Auth;

/**
 * Keeps track of the signed-in user and the Super Admin who borrowed their
 * account. The original identity only ever lives in the server-side session,
 * so a visitor cannot forge it from the browser.
 */
final class ImpersonationManager
{
    public const ACTOR_ID_KEY = 'impersonation.actor_id';

    public const ACTOR_NAME_KEY = 'impersonation.actor_name';

    public const ACTOR_DUTY_KEY = 'impersonation.actor_duty';

    public function isActive(): bool
    {
        return Auth::check() && session()->has(self::ACTOR_ID_KEY);
    }

    public function actorId(): ?int
    {
        $id = session()->get(self::ACTOR_ID_KEY);

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * The Super Admin whose account is being borrowed.
     */
    public function impersonator(): ?User
    {
        $id = $this->actorId();

        return $id !== null ? User::query()->find($id) : null;
    }

    /**
     * The name of the Super Admin whose account is being borrowed. Stored in
     * the session so the audit log can stay truthful without an extra query.
     */
    public function impersonatorName(): ?string
    {
        if (! $this->isActive()) {
            return null;
        }

        $name = session()->get(self::ACTOR_NAME_KEY);

        if (is_string($name) && $name !== '') {
            return $name;
        }

        return $this->impersonator()?->name;
    }

    public function canImpersonate(User $target): bool
    {
        $actor = Auth::user();

        return $actor instanceof User
            && $actor->isSuperAdmin()
            && ! $this->isActive()
            && ! $actor->is($target)
            && ! $target->isSuperAdmin();
    }

    /**
     * @throws ImpersonationNotAllowedException
     */
    public function start(User $actor, User $target): void
    {
        $this->ensureCanStart($actor, $target);

        session()->put([
            self::ACTOR_ID_KEY => $actor->getKey(),
            self::ACTOR_NAME_KEY => $actor->name,
            self::ACTOR_DUTY_KEY => session()->get('active_duty'),
        ]);

        session()->put('active_duty', Duty::DEFAULT_VALUE);

        Auth::login($target);
        session()->regenerate();
    }

    /**
     * Return to the original Super Admin. Returns null when the original
     * account no longer exists or is no longer a Super Admin, in which case
     * the session has been ended.
     */
    public function stop(): ?User
    {
        $actor = $this->impersonator();
        $actorDuty = session()->get(self::ACTOR_DUTY_KEY);

        $this->forget();

        if ($actor === null || ! $actor->isSuperAdmin()) {
            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();

            return null;
        }

        Auth::login($actor);
        session()->regenerate();

        if (is_string($actorDuty)) {
            session()->put('active_duty', $actorDuty);
        } else {
            session()->forget('active_duty');
        }

        return $actor;
    }

    public function forget(): void
    {
        session()->forget([self::ACTOR_ID_KEY, self::ACTOR_NAME_KEY, self::ACTOR_DUTY_KEY]);
    }

    /**
     * @throws ImpersonationNotAllowedException
     */
    private function ensureCanStart(User $actor, User $target): void
    {
        if (! $actor->isSuperAdmin()) {
            throw new ImpersonationNotAllowedException('Only a Super Admin can impersonate another user.');
        }

        if ($this->isActive()) {
            throw new ImpersonationNotAllowedException('You are already impersonating a user.');
        }

        if ($actor->is($target)) {
            throw new ImpersonationNotAllowedException('You cannot impersonate yourself.');
        }

        if ($target->isSuperAdmin()) {
            throw new ImpersonationNotAllowedException('You cannot impersonate another Super Admin.');
        }
    }
}
