<?php

declare(strict_types=1);

namespace App\Operations\Entities;

use App\Audit\Concerns\AuditsActivity;
use App\Identity\Entities\User;
use Database\Factories\ActivityDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'activity_id',
    'activity_expense_id',
    'path',
    'disk',
    'original_name',
    'uploaded_by',
    'uploaded_by_name',
])]
#[UseFactory(ActivityDocumentFactory::class)]
class ActivityDocument extends Model
{
    /** @use HasFactory<ActivityDocumentFactory> */
    use AuditsActivity, HasFactory;

    /**
     * @return BelongsTo<Activity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /**
     * @return BelongsTo<ActivityExpense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(ActivityExpense::class, 'activity_expense_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function displayName(): string
    {
        return $this->original_name ?? basename($this->path);
    }

    public function isPdf(): bool
    {
        return strtolower(pathinfo($this->path, PATHINFO_EXTENSION)) === 'pdf';
    }

    public function isImage(): bool
    {
        return in_array(strtolower(pathinfo($this->path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
    }
}
