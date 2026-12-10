<?php

declare(strict_types=1);

namespace App\Participation\Entities;

use App\Audit\Concerns\AuditsActivity;
use App\Identity\Entities\User;
use Database\Factories\ParticipantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'email',
    'call_name',
    'batch_id',
    'phone',
    'nic',
    'attending',
    'attendance_status',
    'attendance_manually_set',
    'primary_participant_id',
    'relation',
    'campus_member',
    'attended_at',
    'attended_marked_by',
    'import_key',
    'last_imported_at',
    'archived_at',
    'archive_note',
    'archived_by',
])]
#[UseFactory(ParticipantFactory::class)]
class Participant extends Model
{
    /** @use HasFactory<ParticipantFactory> */
    use AuditsActivity, HasFactory;

    protected static function booted(): void
    {
        static::saving(function (self $participant): void {
            if ($participant->isDirty('attending')) {
                $participant->attributes['attendance_status'] = $participant->attending
                    ? AttendanceStatus::Attending->value
                    : AttendanceStatus::NotAttending->value;

                return;
            }

            if ($participant->isDirty('attendance_status')) {
                $participant->attributes['attending'] = $participant->attendanceStatus()->isAttending();
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attending' => 'boolean',
            'attendance_status' => AttendanceStatus::class,
            'attendance_manually_set' => 'boolean',
            'relation' => ParticipantRelation::class,
            'campus_member' => 'boolean',
            'attended_at' => 'datetime',
            'last_imported_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function attendanceStatus(): AttendanceStatus
    {
        return $this->attendance_status ?? ($this->attending
            ? AttendanceStatus::Attending
            : AttendanceStatus::NotAttending);
    }

    public function isAttending(): bool
    {
        return $this->attendanceStatus()->isAttending();
    }

    public function setAttendingAttribute(mixed $value): void
    {
        $this->attributes['attending'] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function setAttendanceStatusAttribute(AttendanceStatus|string $value): void
    {
        $status = $value instanceof AttendanceStatus ? $value : AttendanceStatus::from($value);

        $this->attributes['attendance_status'] = $status->value;
    }

    /**
     * The administrator who archived the participant.
     *
     * @return BelongsTo<User, $this>
     */
    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /**
     * The counter administrator who marked this person as arrived.
     *
     * @return BelongsTo<User, $this>
     */
    public function attendedMarkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attended_marked_by');
    }

    /**
     * The participant's batch.
     *
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * Recorded attendance changes for this participant.
     *
     * @return HasMany<AttendanceChange, $this>
     */
    public function attendanceChanges(): HasMany
    {
        return $this->hasMany(AttendanceChange::class);
    }

    /**
     * The participant this relation is attending with.
     *
     * @return BelongsTo<Participant, $this>
     */
    public function primaryParticipant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'primary_participant_id');
    }

    /**
     * Additional people attending with this participant.
     *
     * @return HasMany<Participant, $this>
     */
    public function relatedParticipants(): HasMany
    {
        return $this->hasMany(Participant::class, 'primary_participant_id');
    }

    /**
     * Payments recorded for this participant.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Tickets issued to this participant.
     *
     * @return HasMany<IssuedTicket, $this>
     */
    public function issuedTickets(): HasMany
    {
        return $this->hasMany(IssuedTicket::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * The number of people this ticket covers.
     */
    public function attendingCount(): int
    {
        $attendingRelations = $this->relationLoaded('relatedParticipants')
            ? $this->relatedParticipants->filter(fn (Participant $relation): bool => $relation->isAttending())->count()
            : $this->relatedParticipants()->where('attendance_status', AttendanceStatus::Attending->value)->count();

        return ($this->isAttending() ? 1 : 0) + $attendingRelations;
    }
}
