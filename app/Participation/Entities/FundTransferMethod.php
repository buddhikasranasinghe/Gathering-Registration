<?php

declare(strict_types=1);

namespace App\Participation\Entities;

enum FundTransferMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::BankTransfer => 'Bank transfer',
        };
    }
}
