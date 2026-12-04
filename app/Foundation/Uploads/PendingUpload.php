<?php

declare(strict_types=1);

namespace App\Foundation\Uploads;

/**
 * A file that the browser has already uploaded to the storage disk and that is
 * waiting to be attached to a domain record.
 */
final readonly class PendingUpload
{
    public function __construct(
        public string $key,
        public string $name,
    ) {}
}
