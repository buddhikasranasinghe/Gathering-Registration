<?php

declare(strict_types=1);

namespace App\Audit\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Adds an append-only change history to a model.
 *
 * Every create, update and delete is recorded with the actor, the old values
 * and the new values. Sensitive and noisy columns are never written to the log.
 */
trait AuditsActivity
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->logExcept([
                'password',
                'remember_token',
                'last_imported_at',
            ]);
    }
}
