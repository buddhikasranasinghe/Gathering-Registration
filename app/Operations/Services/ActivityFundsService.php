<?php

declare(strict_types=1);

namespace App\Operations\Services;

use App\Operations\Entities\Activity;
use Illuminate\Database\Eloquent\Collection;

final class ActivityFundsService
{
    /**
     * @return array{
     *     totals: array{activities: int, allocated: float, paidToActivities: float, unspentBudget: float, cashBalance: float},
     *     activities: Collection<int, Activity>
     * }
     */
    public function summary(float $participantCollections): array
    {
        $activities = Activity::query()
            ->withSum('expenses', 'amount')
            ->orderByRaw('scheduled_at IS NULL')
            ->orderBy('scheduled_at')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $allocated = round((float) $activities->sum(fn (Activity $activity): float => (float) $activity->budget_amount), 2);
        $paidToActivities = round((float) $activities->sum(fn (Activity $activity): float => $activity->paidAmount()), 2);

        return [
            'totals' => [
                'activities' => $activities->count(),
                'allocated' => $allocated,
                'paidToActivities' => $paidToActivities,
                'unspentBudget' => round($allocated - $paidToActivities, 2),
                'cashBalance' => round($participantCollections - $paidToActivities, 2),
            ],
            'activities' => $activities,
        ];
    }
}
