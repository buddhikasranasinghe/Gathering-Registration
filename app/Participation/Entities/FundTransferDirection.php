<?php

declare(strict_types=1);

namespace App\Participation\Entities;

enum FundTransferDirection: string
{
    case BatchToMain = 'batch_to_main';
    case BatchToOrganiser = 'batch_to_organiser';
    case MainToBatch = 'main_to_batch';
    case MainToOrganiser = 'main_to_organiser';
    case OrganiserToMain = 'organiser_to_main';
    case OrganiserToBatch = 'organiser_to_batch';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, self>
     */
    public static function batchOutflows(): array
    {
        return [self::BatchToMain, self::BatchToOrganiser];
    }

    /**
     * @return array<int, self>
     */
    public static function batchInflows(): array
    {
        return [self::MainToBatch, self::OrganiserToBatch];
    }

    /**
     * @return array<int, self>
     */
    public static function mainInflows(): array
    {
        return [self::BatchToMain, self::OrganiserToMain];
    }

    /**
     * @return array<int, self>
     */
    public static function mainOutflows(): array
    {
        return [self::MainToBatch, self::MainToOrganiser];
    }

    /**
     * @return array<int, self>
     */
    public static function organiserInflows(): array
    {
        return [self::BatchToOrganiser, self::MainToOrganiser];
    }

    /**
     * @return array<int, self>
     */
    public static function organiserOutflows(): array
    {
        return [self::OrganiserToMain, self::OrganiserToBatch];
    }

    public function label(): string
    {
        return match ($this) {
            self::BatchToMain => 'Batch to Main Treasurer',
            self::BatchToOrganiser => 'Batch to organiser',
            self::MainToBatch => 'Main Treasurer to batch',
            self::MainToOrganiser => 'Main Treasurer to organiser',
            self::OrganiserToMain => 'Organiser to Main Treasurer',
            self::OrganiserToBatch => 'Organiser to batch',
        };
    }
}
