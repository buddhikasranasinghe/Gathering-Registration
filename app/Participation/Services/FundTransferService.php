<?php

declare(strict_types=1);

namespace App\Participation\Services;

use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferMethod;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class FundTransferService
{
    /**
     * Users who may receive a handover: the Main Treasurer or any organiser.
     *
     * @return Collection<int, User>
     */
    public function recipients(): Collection
    {
        return User::query()
            ->where(function (Builder $query): void {
                $query->where('role', UserRole::MainTreasurer->value)
                    ->orWhereHas('organisedActivities');
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'role']);
    }

    /**
     * @param  array{toUserId: int, amount: float, method: FundTransferMethod, reference: ?string, note: ?string, handedOverAt: DateTimeInterface}  $data
     */
    public function create(Batch $batch, User $from, array $data): FundTransfer
    {
        $to = User::query()->findOrFail($data['toUserId']);

        /**
         * @throws Throwable
         */
        return DB::transaction(function () use ($batch, $from, $to, $data): FundTransfer {
            Batch::query()->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();

            $balance = $this->balanceInHand($batch);

            if ($data['amount'] > $balance) {
                throw ValidationException::withMessages([
                    'amount' => 'This amount is more than the batch balance in hand.',
                ]);
            }

            return FundTransfer::query()->create([
                'batch_id' => $batch->getKey(),
                'from_user_id' => $from->getKey(),
                'to_user_id' => $to->getKey(),
                'from_user_name' => $from->name,
                'to_user_name' => $to->name,
                'amount' => $data['amount'],
                'method' => $data['method'],
                'reference' => $data['reference'],
                'note' => $data['note'],
                'handed_over_at' => $data['handedOverAt']->format('Y-m-d'),
                'status' => FundTransferStatus::Pending,
            ]);
        });
    }

    /**
     * @throws Throwable
     */
    public function confirm(FundTransfer $fundTransfer, User $actor): FundTransfer
    {
        return $this->transition($fundTransfer, $actor, FundTransferStatus::Confirmed);
    }

    /**
     * @throws Throwable
     */
    public function reject(FundTransfer $fundTransfer, User $actor): FundTransfer
    {
        return $this->transition($fundTransfer, $actor, FundTransferStatus::Rejected);
    }

    /**
     * @throws Throwable
     */
    public function cancel(FundTransfer $fundTransfer, User $actor): FundTransfer
    {
        return $this->transition($fundTransfer, $actor, FundTransferStatus::Cancelled);
    }

    /**
     * @return array{collected: float, handedOver: float, pending: float, inHand: float, history: Collection<int, FundTransfer>}
     */
    public function forBatch(Batch $batch): array
    {
        $history = FundTransfer::query()
            ->where('batch_id', $batch->getKey())
            ->with([
                'fromUser:id,name',
                'toUser:id,name',
                'confirmedBy:id,name',
            ])
            ->orderByDesc('handed_over_at')
            ->orderByDesc('id')
            ->get();

        $collected = $this->collectedFor($batch);
        $handedOver = round((float) $history->where('status', FundTransferStatus::Confirmed)->sum('amount'), 2);

        return [
            'collected' => $collected,
            'handedOver' => $handedOver,
            'pending' => round((float) $history->where('status', FundTransferStatus::Pending)->sum('amount'), 2),
            'inHand' => round($collected - $handedOver, 2),
            'history' => $history,
        ];
    }

    /**
     * Add handover columns to the global batch breakdown and collect pending handovers.
     *
     * @param  Collection<int, array<string, mixed>>  $batchRows
     * @return array{batches: Collection<int, array<string, mixed>>, totals: array{handedOver: float, pending: float, inHand: float}, pending: Collection<int, FundTransfer>}
     */
    public function overview(Collection $batchRows): array
    {
        $sums = FundTransfer::query()
            ->get(['batch_id', 'status', 'amount'])
            ->groupBy('batch_id');

        $batches = $batchRows
            ->map(function (array $row) use ($sums): array {
                $batchId = $row['batchId'] ?? null;
                $batchSums = $batchId === null ? collect() : $sums->get($batchId, collect());
                $handedOver = round((float) $batchSums->where('status', FundTransferStatus::Confirmed)->sum('amount'), 2);

                return [
                    ...$row,
                    'handedOver' => $handedOver,
                    'pendingHandover' => round((float) $batchSums->where('status', FundTransferStatus::Pending)->sum('amount'), 2),
                    'inHand' => round((float) $row['collected'] - $handedOver, 2),
                ];
            })
            ->values();

        return [
            'batches' => $batches,
            'totals' => [
                'handedOver' => round((float) $batches->sum('handedOver'), 2),
                'pending' => round((float) $batches->sum('pendingHandover'), 2),
                'inHand' => round((float) $batches->sum('inHand'), 2),
            ],
            'pending' => $this->pendingTransfers(),
        ];
    }

    /**
     * @return Collection<int, FundTransfer>
     */
    public function pendingFor(User $user): Collection
    {
        return $this->pendingTransfers()
            ->where('to_user_id', $user->getKey())
            ->values();
    }

    /**
     * @return Collection<int, FundTransfer>
     */
    private function pendingTransfers(): Collection
    {
        return FundTransfer::query()
            ->where('status', FundTransferStatus::Pending)
            ->with([
                'batch:id,name',
                'fromUser:id,name',
                'toUser:id,name',
            ])
            ->orderBy('handed_over_at')
            ->orderBy('id')
            ->get();
    }

    private function balanceInHand(Batch $batch): float
    {
        $collected = $this->collectedFor($batch);
        $handedOver = (float) FundTransfer::query()
            ->where('batch_id', $batch->getKey())
            ->where('status', FundTransferStatus::Confirmed)
            ->sum('amount');

        return round($collected - $handedOver, 2);
    }

    private function collectedFor(Batch $batch): float
    {
        $primaryIds = Participant::query()
            ->where('batch_id', $batch->getKey())
            ->whereNull('archived_at')
            ->whereNull('primary_participant_id')
            ->pluck('id');

        $relationIds = Participant::query()
            ->whereIn('primary_participant_id', $primaryIds)
            ->whereNull('archived_at')
            ->pluck('id');

        $collected = Payment::query()
            ->whereIn('participant_id', $primaryIds->concat($relationIds))
            ->sum('amount');

        return round((float) $collected, 2);
    }

    /**
     * @throws Throwable
     */
    private function transition(FundTransfer $fundTransfer, User $actor, FundTransferStatus $status): FundTransfer
    {
        return DB::transaction(function () use ($fundTransfer, $actor, $status): FundTransfer {
            $locked = FundTransfer::query()
                ->whereKey($fundTransfer->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== FundTransferStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => 'This handover is no longer pending.',
                ]);
            }

            $locked->status = $status;

            if ($status === FundTransferStatus::Confirmed) {
                $locked->confirmed_by = $actor->getKey();
                $locked->confirmed_at = now();
            }

            $locked->save();

            return $locked;
        });
    }
}
