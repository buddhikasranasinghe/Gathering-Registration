<?php

declare(strict_types=1);

namespace App\Identity\Entities;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case MainTreasurer = 'main_treasurer';
    case Admin = 'admin';
    case Counter = 'counter';
    case User = 'user';

    /**
     * The order roles are shown and stored as the primary role.
     */
    public function order(): int
    {
        return match ($this) {
            self::SuperAdmin => 0,
            self::MainTreasurer => 1,
            self::Admin => 2,
            self::Counter => 3,
            self::User => 4,
        };
    }

    /**
     * Pick the primary role when a user holds more than one.
     *
     * @param  array<int, self>  $roles
     */
    public static function primaryFor(array $roles): self
    {
        foreach ([self::SuperAdmin, self::MainTreasurer, self::Admin, self::Counter] as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }

        return self::User;
    }

    /**
     * Human readable name used in the interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::MainTreasurer => 'Main Treasurer',
            self::Admin => 'Treasurer',
            self::Counter => 'Counter',
            self::User => 'User',
        };
    }
}
