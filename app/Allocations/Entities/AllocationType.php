<?php

declare(strict_types=1);

namespace App\Allocations\Entities;

use App\Audit\Concerns\AuditsActivity;
use Database\Factories\AllocationTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'per_attendee_quantity', 'is_active'])]
#[UseFactory(AllocationTypeFactory::class)]
class AllocationType extends Model
{
    /** @use HasFactory<AllocationTypeFactory> */
    use AuditsActivity, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'per_attendee_quantity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Units a ticket is entitled to for this allocation type.
     */
    public function entitlementFor(int $attendeeCount): int
    {
        return $this->per_attendee_quantity * $attendeeCount;
    }
}
