<?php

declare(strict_types=1);

namespace App\Participation\Entities;

use App\Audit\Concerns\AuditsActivity;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use Database\Factories\FundTransferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

#[Fillable([
    'batch_id',
    'activity_id',
    'direction',
    'from_user_id',
    'to_user_id',
    'from_user_name',
    'to_user_name',
    'amount',
    'method',
    'reference',
    'receipt_path',
    'note',
    'handed_over_at',
    'status',
    'confirmed_by',
    'confirmed_at',
])]
#[UseFactory(FundTransferFactory::class)]
class FundTransfer extends Model
{
    /** @use HasFactory<FundTransferFactory> */
    use AuditsActivity, HasFactory;

    public const RECEIPT_ACCEPT = '.pdf,.jpg,.jpeg,.png,.heic,.heif';

    public const RECEIPT_MIMES = 'pdf,jpg,jpeg,png,heic,heif';

    protected static function booted(): void
    {
        static::updating(function (self $transfer): void {
            if ($transfer->getRawOriginal('status') !== FundTransferStatus::Pending->value && $transfer->isDirty()) {
                throw new RuntimeException('A finished handover cannot be changed.');
            }
        });

        static::deleting(function (): void {
            throw new RuntimeException('Handovers cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => FundTransferMethod::class,
            'status' => FundTransferStatus::class,
            'direction' => FundTransferDirection::class,
            'handed_over_at' => 'date',
            'confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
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
    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function isPending(): bool
    {
        return $this->status === FundTransferStatus::Pending;
    }

    public function hasReceipt(): bool
    {
        return $this->receipt_path !== null && $this->receipt_path !== '';
    }

    public function isConfirmed(): bool
    {
        return $this->status === FundTransferStatus::Confirmed;
    }

    public function isPendingFor(User $user): bool
    {
        return $this->isPending() && $this->to_user_id === $user->getKey();
    }

    public function wasSentBy(User $user): bool
    {
        return $this->from_user_id === $user->getKey();
    }

    public function fromUserName(): string
    {
        return $this->from_user_name ?? $this->fromUser?->name ?? '—';
    }

    public function toUserName(): string
    {
        return $this->to_user_name ?? $this->toUser?->name ?? '—';
    }
}
