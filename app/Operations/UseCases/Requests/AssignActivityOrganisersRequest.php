<?php

declare(strict_types=1);

namespace App\Operations\UseCases\Requests;

use App\Operations\Entities\Activity;

final readonly class AssignActivityOrganisersRequest
{
    /**
     * @param  array<int, int>  $organiserIds
     */
    public function __construct(
        public Activity $activity,
        public array $organiserIds,
        public int $assignedBy,
    ) {}
}
