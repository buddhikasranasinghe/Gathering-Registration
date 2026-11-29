<?php

declare(strict_types=1);

namespace App\Participation\Entities;

enum AttendanceStatus: string
{
    case Attending = 'attending';
    case Tentative = 'tentative';
    case NotAttending = 'not_attending';

    public function label(): string
    {
        return match ($this) {
            self::Attending => 'Attending',
            self::Tentative => 'Tentative',
            self::NotAttending => 'Not attending',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Attending => 'emerald',
            self::Tentative => 'amber',
            self::NotAttending => 'slate',
        };
    }

    public function isAttending(): bool
    {
        return $this === self::Attending;
    }
}
