<?php

declare(strict_types=1);

namespace App\Participation\Entities;

enum FundTransferStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /**
     * Statuses that still represent money which has moved between holders.
     *
     * Money leaves the sender's hands when it is handed over, not when the
     * recipient confirms it, so pending transfers count towards cash balances.
     *
     * @return array<int, self>
     */
    public static function countedInBalances(): array
    {
        return [self::Pending, self::Confirmed];
    }

    /**
     * @return array<int, string>
     */
    public static function countedInBalanceValues(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::countedInBalances());
    }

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
