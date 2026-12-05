<?php

declare(strict_types=1);

namespace App\Participation\Services;

use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferStatus;

final class RefundReserveService
{
    /**
     * @var array{total: float, byHolder: array<string, float>}|null
     */
    private ?array $summary = null;

    public function __construct(private readonly TreasuryReportService $reports) {}

    /**
     * Refundable amounts come from current attendance, which has no effective date.
     * Replaying confirmed transfers therefore keeps the reserve attached to wherever
     * those collections were moved.
     *
     * @return array{total: float, byHolder: array<string, float>}
     */
    public function summary(): array
    {
        if ($this->summary !== null) {
            return $this->summary;
        }

        $buckets = [];

        foreach ($this->reports->overview()['batches'] as $row) {
            $batchId = $row['batchId'] === null ? null : (int) $row['batchId'];
            $buckets[$this->batchKey($batchId)] = round(max(0.0, (float) $row['refundable']), 2);
        }

        $transfers = FundTransfer::query()
            ->whereIn('status', FundTransferStatus::countedInBalanceValues())
            ->orderBy('handed_over_at')
            ->orderBy('id')
            ->get([
                'id',
                'batch_id',
                'activity_id',
                'direction',
                'from_user_id',
                'to_user_id',
                'amount',
            ]);

        foreach ($transfers as $transfer) {
            [$from, $to] = $this->transferHolders($transfer);
            $reserveInTransit = min($buckets[$from] ?? 0.0, round((float) $transfer->amount, 2));

            if ($reserveInTransit <= 0.0) {
                continue;
            }

            $buckets[$from] = round(($buckets[$from] ?? 0.0) - $reserveInTransit, 2);
            $buckets[$to] = round(($buckets[$to] ?? 0.0) + $reserveInTransit, 2);
        }

        $buckets = array_filter($buckets, static fn (float $amount): bool => $amount > 0.0);

        return $this->summary = [
            'total' => round((float) array_sum($buckets), 2),
            'byHolder' => $buckets,
        ];
    }

    public function total(): float
    {
        return $this->summary()['total'];
    }

    public function forBatch(Batch $batch): float
    {
        return $this->forBatchId($batch->getKey());
    }

    public function forBatchId(?int $batchId): float
    {
        return $this->amountAt($this->batchKey($batchId));
    }

    public function forMain(): float
    {
        return $this->amountAt('main');
    }

    public function forOrganisers(): float
    {
        $amount = 0.0;

        foreach ($this->summary()['byHolder'] as $holder => $reserved) {
            if (str_starts_with($holder, 'activity:')) {
                $amount += $reserved;
            }
        }

        return round($amount, 2);
    }

    public function forActivity(Activity $activity, ?User $organiser = null): float
    {
        $prefix = $this->organiserPrefix($activity->getKey());
        $amount = 0.0;

        foreach ($this->summary()['byHolder'] as $holder => $reserved) {
            if ($organiser === null
                ? str_starts_with($holder, $prefix)
                : $holder === $prefix.$organiser->getKey()) {
                $amount += $reserved;
            }
        }

        return round($amount, 2);
    }

    private function amountAt(string $holder): float
    {
        return round($this->summary()['byHolder'][$holder] ?? 0.0, 2);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function transferHolders(FundTransfer $transfer): array
    {
        $batch = $this->batchKey($transfer->batch_id);

        return match ($transfer->direction) {
            FundTransferDirection::BatchToMain => [$batch, 'main'],
            FundTransferDirection::BatchToOrganiser => [
                $batch,
                $this->organiserKey($transfer->activity_id, $transfer->to_user_id),
            ],
            FundTransferDirection::MainToBatch => ['main', $batch],
            FundTransferDirection::MainToOrganiser => [
                'main',
                $this->organiserKey($transfer->activity_id, $transfer->to_user_id),
            ],
            FundTransferDirection::OrganiserToMain => [
                $this->organiserKey($transfer->activity_id, $transfer->from_user_id),
                'main',
            ],
            FundTransferDirection::OrganiserToBatch => [
                $this->organiserKey($transfer->activity_id, $transfer->from_user_id),
                $batch,
            ],
        };
    }

    private function batchKey(?int $batchId): string
    {
        return $batchId === null ? 'unassigned' : 'batch:'.$batchId;
    }

    private function organiserPrefix(int $activityId): string
    {
        return 'activity:'.$activityId.':organiser:';
    }

    private function organiserKey(?int $activityId, ?int $userId): string
    {
        return $this->organiserPrefix($activityId ?? 0).($userId ?? 0);
    }
}
