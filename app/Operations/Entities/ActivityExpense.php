<?php

declare(strict_types=1);

namespace App\Operations\Entities;

use App\Audit\Concerns\AuditsActivity;
use App\Identity\Entities\User;
use App\Participation\Entities\PaymentMethod;
use Database\Factories\ActivityExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'activity_id',
    'amount',
    'kind',
    'paid_at',
    'method',
    'note',
    'recorded_by',
    'recorded_by_name',
    'updated_by',
    'updated_by_name',
])]
#[UseFactory(ActivityExpenseFactory::class)]
class ActivityExpense extends Model
{
    /** @use HasFactory<ActivityExpenseFactory> */
    use AuditsActivity, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'kind' => ExpenseKind::class,
            'paid_at' => 'datetime',
            'method' => PaymentMethod::class,
        ];
    }

    /**
     * @return BelongsTo<Activity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function addedBy(): string
    {
        return $this->recorded_by_name ?? $this->recordedBy?->name ?? '—';
    }

    public function lastUpdatedBy(): ?string
    {
        return $this->updated_by_name ?? $this->updatedBy?->name;
    }

    /**
     * @return HasMany<ActivityDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ActivityDocument::class);
    }
}
