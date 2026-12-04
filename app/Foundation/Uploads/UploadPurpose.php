<?php

declare(strict_types=1);

namespace App\Foundation\Uploads;

enum UploadPurpose: string
{
    case PaymentSlip = 'payment_slip';
    case FundTransferReceipt = 'fund_transfer_receipt';
    case ActivityDocument = 'activity_document';
    case ParticipantSpreadsheet = 'participant_spreadsheet';

    /**
     * @var array<int, string>
     */
    private const DOCUMENT_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'heic', 'heif'];

    /**
     * @var array<int, string>
     */
    private const HEIC_EXTENSIONS = ['heic', 'heif'];

    /**
     * @var array<string, string>
     */
    private const CONTENT_TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'heic' => 'image/heic',
        'heif' => 'image/heif',
        'csv' => 'text/csv',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /**
     * The content types a file's bytes may report for each extension.
     *
     * @var array<string, array<int, string>>
     */
    private const MIME_TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'csv' => ['text/plain', 'text/csv', 'application/csv', 'text/x-csv', 'application/vnd.ms-excel'],
        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/octet-stream',
        ],
    ];

    public function directory(): string
    {
        return match ($this) {
            self::PaymentSlip => 'payment-slips',
            self::FundTransferReceipt => 'fund-transfer-receipts',
            self::ActivityDocument => 'activity-documents',
            self::ParticipantSpreadsheet => 'participant-imports',
        };
    }

    public function incomingDirectory(?string $scope = null): string
    {
        $directory = $this->directory().'/incoming';

        if ($this === self::ActivityDocument && $scope !== null) {
            return $directory.'/'.$scope;
        }

        return $directory;
    }

    /**
     * @return array<int, string>
     */
    public function extensions(): array
    {
        return match ($this) {
            self::ParticipantSpreadsheet => ['csv', 'xlsx'],
            default => self::DOCUMENT_EXTENSIONS,
        };
    }

    public function accept(): string
    {
        return '.'.implode(',.', $this->extensions());
    }

    public function maxBytes(): int
    {
        return 5 * 1024 * 1024;
    }

    public function maxKilobytes(): int
    {
        return 5 * 1024;
    }

    public function contentType(string $extension): string
    {
        return self::CONTENT_TYPES[strtolower($extension)] ?? 'application/octet-stream';
    }

    /**
     * Whether the purpose accepts HEIC/HEIF images that need converting.
     */
    public function supportsHeic(): bool
    {
        return array_intersect(self::HEIC_EXTENSIONS, $this->extensions()) !== [];
    }

    /**
     * @return array<int, string>
     */
    public function heicExtensions(): array
    {
        return array_values(array_intersect(self::HEIC_EXTENSIONS, $this->extensions()));
    }

    /**
     * @return array<int, string>
     */
    public function allowedMimeTypes(string $extension): array
    {
        return self::MIME_TYPES[strtolower($extension)] ?? [];
    }

    public function label(): string
    {
        return match ($this) {
            self::PaymentSlip => 'payment slip',
            self::FundTransferReceipt => 'receipt',
            self::ActivityDocument => 'document',
            self::ParticipantSpreadsheet => 'spreadsheet',
        };
    }
}
