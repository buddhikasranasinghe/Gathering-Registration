<?php

declare(strict_types=1);

namespace App\Participation\Entities;

enum FundTransferStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Confirmed => 'Confirmed',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeTone(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Confirmed => 'emerald',
            self::Rejected, self::Cancelled => 'neutral',
        };
    }
}
