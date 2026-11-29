<?php

declare(strict_types=1);

namespace App\Participation\Entities;

use App\Identity\Entities\User;
use Database\Factories\AttendanceChangeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'participant_id',
    'participant_from',
    'participant_status_from',
    'participant_to',
    'participant_status_to',
    'relation_id',
    'relation_type',
    'relation_name_from',
    'relation_name_to',
    'relation_from',
    'relation_status_from',
    'relation_to',
    'relation_status_to',
    'changed_by',
])]
#[UseFactory(AttendanceChangeFactory::class)]
class AttendanceChange extends Model
{
    /** @use HasFactory<AttendanceChangeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'participant_from' => 'boolean',
            'participant_status_from' => AttendanceStatus::class,
            'participant_to' => 'boolean',
            'participant_status_to' => AttendanceStatus::class,
            'relation_type' => ParticipantRelation::class,
            'relation_from' => 'boolean',
            'relation_status_from' => AttendanceStatus::class,
            'relation_to' => 'boolean',
            'relation_status_to' => AttendanceStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /**
     * @return BelongsTo<Participant, $this>
     */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    /**
     * @return BelongsTo<Participant, $this>
     */
    public function relation(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'relation_id');
    }

    /**
     * @return array<int, string>
     */
    public function changes(): array
    {
        $changes = [];

        $participantFrom = $this->attendanceStatus($this->participant_status_from, $this->participant_from);
        $participantTo = $this->attendanceStatus($this->participant_status_to, $this->participant_to);

        if ($participantFrom !== $participantTo) {
            $changes[] = 'Participant: '.$this->attendanceLabel($participantFrom).' → '.$this->attendanceLabel($participantTo);
        }

        $relationLabel = $this->relation_type?->label() ?? 'relation';

        $relationFrom = $this->attendanceStatus($this->relation_status_from, $this->relation_from);
        $relationTo = $this->attendanceStatus($this->relation_status_to, $this->relation_to);

        if ($relationFrom === null && $relationTo !== null) {
            $changes[] = 'Added '.$this->relation_name_to.' ('.$relationLabel.') as '.$this->attendanceLabel($relationTo);
        } elseif ($relationTo === null && $relationFrom !== null) {
            $changes[] = 'Removed '.$this->relation_name_from.' ('.$relationLabel.')';
        } else {
            if ($this->relation_name_from !== $this->relation_name_to
                && ($this->relation_name_from !== null || $this->relation_name_to !== null)) {
                $changes[] = 'Relation name: '.($this->relation_name_from ?? 'none').' → '.($this->relation_name_to ?? 'none');
            }

            if ($relationFrom !== $relationTo && $relationFrom !== null) {
                $changes[] = ($this->relation_name_to ?? $relationLabel).': '.$this->attendanceLabel($relationFrom).' → '.$this->attendanceLabel($relationTo);
            }
        }

        return $changes;
    }

    private function attendanceStatus(?AttendanceStatus $status, ?bool $attending): ?AttendanceStatus
    {
        if ($status !== null) {
            return $status;
        }

        return match ($attending) {
            true => AttendanceStatus::Attending,
            false => AttendanceStatus::NotAttending,
            null => null,
        };
    }

    private function attendanceLabel(?AttendanceStatus $status): string
    {
        return $status?->label() ?? 'Unknown';
    }
}
