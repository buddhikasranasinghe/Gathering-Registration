<?php

declare(strict_types=1);

namespace App\Operations\Entities;

use App\Audit\Concerns\AuditsActivity;
use App\Identity\Entities\User;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'scheduled_at',
    'budget_amount',
    'agreed_amount',
    'vendor_id',
    'notes',
    'completed_at',
    'completed_by',
    'created_by',
])]
#[UseFactory(ActivityFactory::class)]
class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use AuditsActivity, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'date',
            'budget_amount' => 'decimal:2',
            'agreed_amount' => 'decimal:2',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    /**
     * Users assigned to organise this activity.
     *
     * @return BelongsToMany<User, $this>
     */
    public function organisers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'activity_organisers')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    /**
     * @return HasMany<ActivityExpense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(ActivityExpense::class);
    }

    /**
     * @return HasMany<ActivityDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ActivityDocument::class);
    }

    public function paidAmount(): float
    {
        $attributes = $this->getAttributes();

        if (array_key_exists('expenses_sum_amount', $attributes)) {
            return round((float) $attributes['expenses_sum_amount'], 2);
        }

        $total = $this->relationLoaded('expenses')
            ? $this->expenses->sum('amount')
            : $this->expenses()->sum('amount');

        return round((float) $total, 2);
    }

    public function stillToPay(): ?float
    {
        if ($this->agreed_amount === null) {
            return null;
        }

        return round(max(0.0, (float) $this->agreed_amount - $this->paidAmount()), 2);
    }

    public function budgetLeft(): float
    {
        return round((float) $this->budget_amount - $this->paidAmount(), 2);
    }

    public function isOverBudget(): bool
    {
        return $this->budgetLeft() < 0.0;
    }

    public function hasOrganiser(User $user): bool
    {
        if ($this->relationLoaded('organisers')) {
            return $this->organisers
                ->contains(fn (User $organiser): bool => $organiser->getKey() === $user->getKey());
        }

        return $this->organisers()->whereKey($user->getKey())->exists();
    }
}
