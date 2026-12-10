<?php

declare(strict_types=1);

namespace App\Allocations\Entities;

use App\Audit\Concerns\AuditsActivity;
use App\Identity\Entities\User;
use App\Participation\Entities\IssuedTicket;
use Database\Factories\AllocationIssueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['issued_ticket_id', 'allocation_type_id', 'quantity', 'issued_by', 'issued_by_name'])]
#[UseFactory(AllocationIssueFactory::class)]
class AllocationIssue extends Model
{
    /** @use HasFactory<AllocationIssueFactory> */
    use AuditsActivity, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    /**
     * The ticket this allocation was handed out for.
     *
     * @return BelongsTo<IssuedTicket, $this>
     */
    public function issuedTicket(): BelongsTo
    {
        return $this->belongsTo(IssuedTicket::class);
    }

    /**
     * The allocation type that was handed out.
     *
     * @return BelongsTo<AllocationType, $this>
     */
    public function allocationType(): BelongsTo
    {
        return $this->belongsTo(AllocationType::class);
    }

    /**
     * The administrator who handed out the allocation.
     *
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
