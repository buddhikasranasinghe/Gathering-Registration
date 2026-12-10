<?php

declare(strict_types=1);

namespace App\Identity\Entities;

enum Duty: string
{
    case MainTreasurer = 'main_treasurer';
    case BatchTreasurer = 'batch_treasurer';
    case Organiser = 'organiser';
    case Counter = 'counter';

    /**
     * Session value used for the account role view.
     */
    public const DEFAULT_VALUE = 'default';

    /**
     * Human readable name used in the interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::MainTreasurer => UserRole::MainTreasurer->label(),
            self::BatchTreasurer => UserRole::Admin->label(),
            self::Organiser => 'Organiser',
            self::Counter => UserRole::Counter->label(),
        };
    }

    /**
     * The stored role that grants this duty.
     */
    public function role(): UserRole
    {
        return match ($this) {
            self::MainTreasurer => UserRole::MainTreasurer,
            self::BatchTreasurer => UserRole::Admin,
            self::Organiser => UserRole::User,
            self::Counter => UserRole::Counter,
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $duty): string => $duty->value, self::cases());
    }
}
