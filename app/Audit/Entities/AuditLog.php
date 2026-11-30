<?php

declare(strict_types=1);

namespace App\Audit\Entities;

use App\Identity\Entities\User;
use App\Identity\Services\ImpersonationManager;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityDocument;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Entities\Vendor;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * An immutable record of something that happened in the application.
 *
 * Entries can only be created. Updating or deleting an entry is blocked at the
 * model level so the history stays trustworthy even if a future screen tries.
 */
class AuditLog extends SpatieActivity
{
    protected $table = 'activity_log';

    protected static function booted(): void
    {
        static::creating(function (self $log): void {
            $properties = $log->properties?->all() ?? [];
            $properties['causer_name'] ??= auth()->user()?->name;

            $impersonatorName = app(ImpersonationManager::class)->impersonatorName();

            if ($impersonatorName !== null) {
                $properties['impersonated_by_name'] ??= $impersonatorName;
            }

            $properties['subject_name'] ??= self::resolveSubjectName($log->subject);
            $log->properties = $properties;
        });

        static::updating(function (): void {
            throw new RuntimeException('Audit log entries cannot be changed.');
        });

        static::deleting(function (): void {
            throw new RuntimeException('Audit log entries cannot be deleted.');
        });
    }

    /**
     * Capture the record's name so deleted or renamed records stay readable.
     */
    private static function resolveSubjectName(?Model $subject): ?string
    {
        return match (true) {
            $subject instanceof ActivityExpense => $subject->activity?->name,
            $subject instanceof Payment => $subject->participant?->name,
            $subject instanceof ActivityDocument => $subject->activity?->name,
            $subject instanceof FundTransfer => $subject->batch?->name,
            $subject instanceof IssuedTicket => $subject->ticket_number,
            $subject instanceof Activity,
            $subject instanceof Vendor,
            $subject instanceof Participant,
            $subject instanceof Batch,
            $subject instanceof User => $subject->name,
            default => null,
        };
    }

    /**
     * Friendly labels for every record type that can appear in the log.
     *
     * @return array<string, string>
     */
    public static function subjectLabels(): array
    {
        return [
            'App\\Participation\\Entities\\Payment' => 'Payment',
            'App\\Operations\\Entities\\ActivityExpense' => 'Activity payment',
            'App\\Operations\\Entities\\ActivityDocument' => 'Document',
            'App\\Operations\\Entities\\Activity' => 'Activity',
            'App\\Operations\\Entities\\Vendor' => 'Vendor',
            'App\\Participation\\Entities\\Participant' => 'Participant',
            'App\\Participation\\Entities\\IssuedTicket' => 'Ticket',
            'App\\Participation\\Entities\\FundTransfer' => 'Fund handover',
            'App\\Participation\\Entities\\Batch' => 'Batch',
            'App\\Identity\\Entities\\User' => 'User',
        ];
    }

    /**
     * The name of the person who performed the action.
     */
    public function actorName(): string
    {
        return $this->getProperty('causer_name')
            ?? $this->causer?->name
            ?? 'System';
    }

    /**
     * A friendly name for the kind of record that was changed.
     */
    public function subjectLabel(): string
    {
        if ($this->subject_type === null) {
            return 'Record';
        }

        return self::subjectLabels()[$this->subject_type]
            ?? Str::headline(class_basename($this->subject_type));
    }

    /**
     * A friendly name for what happened.
     */
    public function actionLabel(): string
    {
        return match ($this->event) {
            'created' => 'Created',
            'updated' => 'Updated',
            'deleted' => 'Deleted',
            'assigned' => 'Organisers changed',
            'resent' => 'Ticket resent',
            default => Str::headline((string) $this->event),
        };
    }
}
