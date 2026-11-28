<?php

declare(strict_types=1);

namespace App\Operations\Entities;

enum ExpenseKind: string
{
    case Advance = 'advance';
    case Final = 'final';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Advance => 'Advance',
            self::Final => 'Final payment',
            self::Other => 'Other',
        };
    }
}
