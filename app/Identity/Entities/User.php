<?php

declare(strict_types=1);

namespace App\Identity\Entities;

use App\Audit\Concerns\AuditsActivity;
use App\Identity\Observers\UserObserver;
use App\Operations\Entities\Activity;
use App\Participation\Entities\Batch;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Payment;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'nickname', 'email', 'password', 'role', 'batch_id'])]
#[Hidden(['password', 'remember_token'])]
#[ObservedBy(UserObserver::class)]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use AuditsActivity, HasFactory, HasRoles, Notifiable;

    private bool $skipRoleSync = false;

    private ?Duty $activeDuty = null;

    private bool $activeDutyResolved = false;

    /** @var array<int, Duty>|null */
    private ?array $availableDutiesCache = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    /**
     * Passcodes issued to the email address of this account.
     *
     * @return HasMany<OneTimePasscode, $this>
     */
    public function oneTimePasscodes(): HasMany
    {
        return $this->hasMany(OneTimePasscode::class, 'email', 'email');
    }

    /**
     * The batch this user belongs to.
     *
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * Payments recorded by this user.
     *
     * @return HasMany<Payment, $this>
     */
    public function recordedPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'recorded_by');
    }

    /**
     * Tickets issued by this user.
     *
     * @return HasMany<IssuedTicket, $this>
     */
    public function issuedTickets(): HasMany
    {
        return $this->hasMany(IssuedTicket::class, 'issued_by');
    }

    /**
     * Activities this user organises.
     *
     * @return BelongsToMany<Activity, $this>
     */
    public function organisedActivities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class, 'activity_organisers')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    /**
     * Whether the account can manage activities, budgets and vendors.
     */
    public function canManageOperations(): bool
    {
        return $this->isSuperAdmin() || $this->isMainTreasurer();
    }

    /**
     * Whether the account can open the operations area at all.
     */
    public function canAccessOperations(): bool
    {
        return $this->canManageOperations() || $this->organisedActivities()->exists();
    }

    /**
     * Whether the account can view or log against the given activity.
     */
    public function canWorkOnActivity(Activity $activity): bool
    {
        return $this->canManageOperations() || $activity->hasOrganiser($this);
    }

    /**
     * Every role held by the account.
     *
     * Spatie stores the real role set. The role column is only a cached
     * primary value, kept for compatibility with existing code.
     *
     * @return array<int, UserRole>
     */
    public function roleSet(): array
    {
        $this->loadMissing('roles');

        $roles = $this->roles
            ->pluck('name')
            ->map(static fn (string $name): ?UserRole => UserRole::tryFrom($name))
            ->filter()
            ->values()
            ->all();

        if ($roles === []) {
            return $this->role instanceof UserRole ? [$this->role] : [];
        }

        usort($roles, static fn (UserRole $left, UserRole $right): int => $left->order() <=> $right->order());

        return $roles;
    }

    public function hasRoleValue(UserRole $role): bool
    {
        return in_array($role, $this->roleSet(), true);
    }

    /**
     * Replace the role set and keep the cached primary role in sync.
     *
     * @param  array<int, UserRole>  $roles
     */
    public function assignRoles(array $roles): void
    {
        $this->skipRoleSync = true;

        try {
            $this->syncRoles(array_map(
                static fn (UserRole $role): Role => Role::findOrCreate($role->value, config('auth.defaults.guard')),
                $roles,
            ));

            $this->unsetRelation('roles');
            $this->forgetAvailableDuties();
            $this->forceFill(['role' => UserRole::primaryFor($roles)])->save();
        } finally {
            $this->skipRoleSync = false;
        }
    }

    public function shouldSyncRolesFromPrimary(): bool
    {
        return ! $this->skipRoleSync;
    }

    /**
     * Whether the account can manage gathering participants.
     */
    public function isAdministrator(): bool
    {
        return $this->isSuperAdmin()
            || $this->isMainTreasurer()
            || $this->hasRoleValue(UserRole::Admin);
    }

    /**
     * Whether the account has the Super Admin role.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRoleValue(UserRole::SuperAdmin);
    }

    /**
     * Whether the account has the Main Treasurer role.
     */
    public function isMainTreasurer(): bool
    {
        return $this->hasRoleValue(UserRole::MainTreasurer);
    }

    /**
     * Whether the account holds a batch treasury.
     */
    public function isBatchTreasurer(): bool
    {
        return $this->hasRoleValue(UserRole::Admin) && $this->batch_id !== null;
    }

    /**
     * Whether the account is restricted to a single batch.
     *
     * A Main Treasurer or Super Admin is never restricted, even when they also
     * hold a batch treasury.
     */
    public function isBatchScoped(): bool
    {
        return $this->hasRoleValue(UserRole::Admin)
            && ! $this->isMainTreasurer()
            && ! $this->isSuperAdmin();
    }

    /**
     * The role name shown in the interface, including the batch where relevant.
     */
    public function displayRoleLabel(): string
    {
        $roles = $this->roleSet();

        if ($roles === []) {
            return UserRole::User->label();
        }

        $label = implode(' + ', array_map(
            static fn (UserRole $role): string => $role->label(),
            $roles,
        ));

        if ($this->isBatchTreasurer() && $this->batch !== null) {
            $label .= ' — '.$this->batch->name;
        }

        return $label;
    }

    /**
     * The account-level role: Super Admin or User.
     */
    public function accountRole(): UserRole
    {
        return $this->isSuperAdmin() ? UserRole::SuperAdmin : UserRole::User;
    }

    /**
     * Every duty held by the account, in switcher order.
     *
     * @return array<int, Duty>
     */
    public function availableDuties(): array
    {
        if ($this->availableDutiesCache !== null) {
            return $this->availableDutiesCache;
        }

        $duties = [];

        if ($this->hasRoleValue(UserRole::MainTreasurer)) {
            $duties[] = Duty::MainTreasurer;
        }

        if ($this->hasRoleValue(UserRole::Admin)) {
            $duties[] = Duty::BatchTreasurer;
        }

        if ($this->hasRoleValue(UserRole::Counter)) {
            $duties[] = Duty::Counter;
        }

        if ($this->organisedActivities()->exists()) {
            $duties[] = Duty::Organiser;
        }

        return $this->availableDutiesCache = $duties;
    }

    public function forgetAvailableDuties(): void
    {
        $this->availableDutiesCache = null;
    }

    public function primaryDuty(): ?Duty
    {
        return $this->availableDuties()[0] ?? null;
    }

    /**
     * The duty the account is acting as. Null means the default account view.
     */
    public function activeDuty(): ?Duty
    {
        if (! $this->activeDutyResolved) {
            return null;
        }

        if ($this->activeDuty !== null && ! in_array($this->activeDuty, $this->availableDuties(), true)) {
            return null;
        }

        return $this->activeDuty;
    }

    public function setActiveDuty(?Duty $duty): void
    {
        $this->activeDuty = $duty;
        $this->activeDutyResolved = true;
    }

    /**
     * The label for a duty, or the account role when no duty is given.
     */
    public function dutyLabel(?Duty $duty = null): string
    {
        $duty ??= $this->primaryDuty();

        if ($duty === null) {
            return $this->accountRole()->label();
        }

        $label = $duty->label();

        if ($duty === Duty::BatchTreasurer && $this->batch !== null) {
            $label .= ' — '.$this->batch->name;
        }

        return $label;
    }

    /**
     * The label for every duty held by the account.
     */
    public function dutySummary(): string
    {
        $duties = $this->availableDuties();

        if ($duties === []) {
            return $this->accountRole()->label();
        }

        return implode(' + ', array_map(
            fn (Duty $duty): string => $this->dutyLabel($duty),
            $duties,
        ));
    }

    public function activeDutyLabel(): string
    {
        $duty = $this->activeDuty();

        return $duty === null ? $this->accountRole()->label() : $this->dutyLabel($duty);
    }

    public function displayName(): string
    {
        $nickname = $this->nickname === null ? '' : trim($this->nickname);

        if ($nickname === '' || strcasecmp($nickname, trim((string) $this->name)) === 0) {
            return (string) $this->name;
        }

        return $this->name.' ('.$nickname.')';
    }

    /**
     * Whether the active view belongs to the Super Admin account area.
     */
    public function activeCanViewAdmin(): bool
    {
        return $this->activeDuty() === null && $this->isSuperAdmin();
    }

    public function activeCanManageParticipants(): bool
    {
        return match ($this->activeDuty()) {
            null => $this->isSuperAdmin(),
            Duty::MainTreasurer, Duty::BatchTreasurer => true,
            Duty::Organiser, Duty::Counter => false,
        };
    }

    public function activeCanViewTreasury(): bool
    {
        return $this->activeCanManageParticipants();
    }

    /**
     * Whether the active view can open the reports area.
     */
    public function activeCanViewReports(): bool
    {
        return match ($this->activeDuty()) {
            null => $this->isSuperAdmin(),
            Duty::MainTreasurer => true,
            Duty::BatchTreasurer, Duty::Organiser, Duty::Counter => false,
        };
    }

    public function activeCanAccessOperations(): bool
    {
        return match ($this->activeDuty()) {
            null => $this->isSuperAdmin(),
            Duty::MainTreasurer, Duty::Organiser => true,
            Duty::BatchTreasurer, Duty::Counter => false,
        };
    }

    public function activeCanManageOperations(): bool
    {
        return match ($this->activeDuty()) {
            null => $this->isSuperAdmin(),
            Duty::MainTreasurer => true,
            Duty::BatchTreasurer, Duty::Organiser, Duty::Counter => false,
        };
    }

    /**
     * Whether the active view can manage ticket allocation entitlements.
     */
    public function activeCanAccessAllocations(): bool
    {
        return match ($this->activeDuty()) {
            null => $this->isSuperAdmin(),
            Duty::MainTreasurer => true,
            Duty::BatchTreasurer, Duty::Organiser, Duty::Counter => false,
        };
    }

    /**
     * Whether the active view can browse issued tickets.
     */
    public function activeCanViewIssuedTickets(): bool
    {
        return match ($this->activeDuty()) {
            null => $this->isSuperAdmin(),
            Duty::MainTreasurer, Duty::BatchTreasurer => true,
            Duty::Organiser, Duty::Counter => false,
        };
    }

    /**
     * Whether the active view can issue allocations at the counter.
     */
    public function activeCanIssueAllocations(): bool
    {
        return match ($this->activeDuty()) {
            null => $this->isSuperAdmin(),
            Duty::Counter => true,
            Duty::MainTreasurer, Duty::BatchTreasurer, Duty::Organiser => false,
        };
    }

    public function activeCanWorkOnActivity(Activity $activity): bool
    {
        return $this->activeCanManageOperations() || $activity->hasOrganiser($this);
    }

    public function activeIsBatchScoped(): bool
    {
        return $this->activeDuty() === Duty::BatchTreasurer;
    }

    /**
     * Whether the active view can open the named area.
     */
    public function canAccessArea(string $area): bool
    {
        return match ($area) {
            'admin' => $this->activeCanViewAdmin(),
            'participants' => $this->activeCanManageParticipants(),
            'treasury' => $this->activeCanViewTreasury(),
            'operations' => $this->activeCanAccessOperations(),
            'allocations' => $this->activeCanAccessAllocations(),
            'tickets' => $this->activeCanViewIssuedTickets(),
            'counter' => $this->activeCanIssueAllocations(),
            default => false,
        };
    }
}
