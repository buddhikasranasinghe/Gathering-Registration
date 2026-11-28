<?php

declare(strict_types=1);

namespace App\Operations\UseCases;

use App\Identity\Entities\User;
use App\Operations\UseCases\Requests\AssignActivityOrganisersRequest;

final class AssignActivityOrganisersUseCase
{
    public function handle(AssignActivityOrganisersRequest $request): void
    {
        $before = $request->activity->organisers()->pluck('users.id')->sort()->values()->all();

        $request->activity->organisers()->syncWithPivotValues(
            $request->organiserIds,
            ['assigned_by' => $request->assignedBy],
        );

        $after = $request->activity->organisers()->pluck('users.id')->sort()->values()->all();

        if ($before === $after) {
            return;
        }

        $names = User::query()
            ->whereIn('id', [...$before, ...$after])
            ->pluck('name', 'id');

        $namesFor = fn (array $ids): array => array_map(
            fn (int $id): string => $names[$id] ?? "User #{$id}",
            $ids,
        );

        activity('audit')
            ->causedBy($request->assignedBy)
            ->performedOn($request->activity)
            ->event('assigned')
            ->withProperties([
                'organisers_from' => $before,
                'organisers_to' => $after,
                'organisers_from_names' => $namesFor($before),
                'organisers_to_names' => $namesFor($after),
            ])
            ->log('Organisers updated');
    }
}
