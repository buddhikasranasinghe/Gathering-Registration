<?php

declare(strict_types=1);

namespace App\Participation\Services;

use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Identity\Entities\UserRole;
use App\Operations\Entities\Activity;
use App\Participation\Entities\Batch;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferDirection;
use App\Participation\Entities\FundTransferMethod;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\Participant;
use App\Participation\Entities\Payment;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class FundTransferService
{
    public function __construct(
        private readonly FundTransferReceiptStorage $receipts,
        private readonly RefundReserveService $reserves,
    ) {}

    /**
     * Users who may receive a batch handover: the Main Treasurer or any organiser.
     *
     * @return Collection<int, User>
     */
    public function recipients(): Collection
    {
        return User::query()
            ->where(function (Builder $query): void {
                $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', UserRole::MainTreasurer->value))
                    ->orWhereHas('organisedActivities');
            })
            ->with(['batch:id,name', 'roles:id,name', 'organisedActivities:id'])
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'nickname', 'role', 'batch_id']);
    }

    /**
     * Users the Main Treasurer may pay: batch treasurers and organisers.
     *
     * @return Collection<int, User>
     */
    public function mainRecipients(): Collection
    {
        return User::query()
            ->where(function (Builder $query): void {
                $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', UserRole::Admin->value))
                    ->orWhereHas('organisedActivities');
            })
            ->with(['batch:id,name', 'roles:id,name', 'organisedActivities:id'])
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'nickname', 'role', 'batch_id']);
    }

    /**
     * Users an organiser may return leftover activity money to.
     *
     * @return Collection<int, User>
     */
    public function returnRecipients(): Collection
    {
        return User::query()
            ->where(function (Builder $query): void {
                $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', UserRole::MainTreasurer->value))
                    ->orWhere(function (Builder $admin): void {
                        $admin->whereHas('roles', fn (Builder $roles) => $roles->where('name', UserRole::Admin->value))
                            ->whereNotNull('batch_id');
                    });
            })
            ->with(['batch:id,name', 'roles:id,name', 'organisedActivities:id'])
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'nickname', 'role', 'batch_id']);
    }

    /**
     * @return Collection<int, Activity>
     */
    public function activities(): Collection
    {
        return Activity::query()
            ->with('organisers:id,name')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);
    }

    /**
     * @param  array{toUserId: int, activityId: ?int, amount: float, method: FundTransferMethod, reference: ?string, receiptKey: ?string, note: ?string, handedOverAt: DateTimeInterface}  $data
     */
    public function create(Batch $batch, User $from, array $data): FundTransfer
    {
        $to = User::query()->findOrFail($data['toUserId']);
        $activity = $data['activityId'] === null
            ? null
            : Activity::query()->findOrFail($data['activityId']);
        $direction = $this->batchDirectionFor($to, $activity);

        if ($to->getKey() === $from->getKey() && $from->activeDuty() !== Duty::BatchTreasurer) {
            throw ValidationException::withMessages([
                'to_user_id' => 'You cannot hand money over to yourself.',
            ]);
        }

        /**
         * @throws Throwable
         */
        return DB::transaction(function () use ($batch, $from, $to, $activity, $direction, $data): FundTransfer {
            Batch::query()->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();

            if ($data['amount'] > $this->usableBalanceInHand($batch)) {
                throw ValidationException::withMessages([
                    'amount' => 'This amount is more than the batch balance in hand.',
                ]);
            }

            if ($direction === FundTransferDirection::BatchToOrganiser
                && $activity !== null
                && $data['amount'] > $this->remainingActivityBudget($activity)) {
                throw ValidationException::withMessages([
                    'amount' => 'This amount is more than the remaining budget for this activity.',
                ]);
            }

            return $this->recordTransfer([
                'batchId' => $batch->getKey(),
                'activityId' => $activity?->getKey(),
                'direction' => $direction,
                'from' => $from,
                'to' => $to,
                ...$data,
            ]);
        });
    }

    /**
     * @param  array{toUserId: int, activityId: ?int, amount: float, method: FundTransferMethod, reference: ?string, receiptKey: ?string, note: ?string, handedOverAt: DateTimeInterface}  $data
     */
    public function createFromMain(User $from, array $data): FundTransfer
    {
        $to = User::query()->findOrFail($data['toUserId']);
        $activity = $data['activityId'] === null
            ? null
            : Activity::query()->findOrFail($data['activityId']);

        if ($to->getKey() === $from->getKey()) {
            if ($activity === null || ! $activity->hasOrganiser($from)) {
                throw ValidationException::withMessages([
                    'to_user_id' => 'You cannot send money to yourself unless you organise the selected activity.',
                ]);
            }

            $direction = FundTransferDirection::MainToOrganiser;
            $batchId = null;
            $activityId = $activity->getKey();
        } elseif ($activity !== null && $activity->hasOrganiser($to)) {
            $direction = FundTransferDirection::MainToOrganiser;
            $batchId = null;
            $activityId = $activity->getKey();
        } elseif ($to->isBatchTreasurer() && $to->batch_id !== null) {
            $direction = FundTransferDirection::MainToBatch;
            $batchId = $to->batch_id;
            $activityId = null;
        } elseif ($to->organisedActivities()->exists()) {
            if ($activity === null || ! $activity->hasOrganiser($to)) {
                throw ValidationException::withMessages([
                    'activity_id' => 'Choose an activity that this organiser is organising.',
                ]);
            }

            $direction = FundTransferDirection::MainToOrganiser;
            $batchId = null;
            $activityId = $activity->getKey();
        } else {
            throw ValidationException::withMessages([
                'to_user_id' => 'Choose a batch treasurer or an organiser.',
            ]);
        }

        /**
         * @throws Throwable
         */
        return DB::transaction(function () use ($from, $to, $activity, $direction, $batchId, $activityId, $data): FundTransfer {
            User::query()->whereKey($from->getKey())->lockForUpdate()->firstOrFail();

            if ($data['amount'] > $this->usableMainBalanceInHand()) {
                throw ValidationException::withMessages([
                    'amount' => 'This amount is more than the Main Treasury balance in hand.',
                ]);
            }

            if ($direction === FundTransferDirection::MainToOrganiser
                && $activity !== null
                && $data['amount'] > $this->remainingActivityBudget($activity)) {
                throw ValidationException::withMessages([
                    'amount' => 'This amount is more than the remaining budget for this activity.',
                ]);
            }

            return $this->recordTransfer([
                'batchId' => $batchId,
                'activityId' => $activityId,
                'direction' => $direction,
                'from' => $from,
                'to' => $to,
                ...$data,
            ]);
        });
    }

    /**
     * @param  array{toUserId: int, amount: float, method: FundTransferMethod, reference: ?string, receiptKey: ?string, note: ?string, handedOverAt: DateTimeInterface}  $data
     */
    public function createFromActivity(Activity $activity, User $from, array $data): FundTransfer
    {
        $to = User::query()->findOrFail($data['toUserId']);

        if ($to->getKey() === $from->getKey() && $from->activeDuty() !== Duty::Organiser) {
            throw ValidationException::withMessages([
                'to_user_id' => 'You cannot hand money over to yourself.',
            ]);
        }

        if (! $activity->isCompleted()) {
            throw ValidationException::withMessages([
                'activity' => 'Mark the activity as completed before returning money.',
            ]);
        }

        $isOrganiser = $activity->hasOrganiser($from);

        if (! $isOrganiser && ! $from->activeCanManageOperations()) {
            throw ValidationException::withMessages([
                'activity' => 'You do not organise this activity.',
            ]);
        }

        if ($to->isMainTreasurer()) {
            $direction = FundTransferDirection::OrganiserToMain;
            $batchId = null;
        } elseif ($to->isBatchTreasurer() && $to->batch_id !== null) {
            $direction = FundTransferDirection::OrganiserToBatch;
            $batchId = $to->batch_id;
        } else {
            throw ValidationException::withMessages([
                'to_user_id' => 'Choose the Main Treasurer or a batch treasurer.',
            ]);
        }

        /**
         * @throws Throwable
         */
        return DB::transaction(function () use ($activity, $from, $to, $direction, $batchId, $isOrganiser, $data): FundTransfer {
            Activity::query()->whereKey($activity->getKey())->lockForUpdate()->firstOrFail();

            $available = $this->usableForActivity($activity, $isOrganiser ? $from : null);

            if ($data['amount'] > $available) {
                throw ValidationException::withMessages([
                    'amount' => 'This amount is more than the balance available for this activity.',
                ]);
            }

            return $this->recordTransfer([
                'batchId' => $batchId,
                'activityId' => $activity->getKey(),
                'direction' => $direction,
                'from' => $from,
                'to' => $to,
                ...$data,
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
     * @return array{collected: float, handedOver: float, received: float, pending: float, incomingPending: float, inHand: float, reserve: float, usableInHand: float, history: Collection<int, FundTransfer>, sent: Collection<int, FundTransfer>, incoming: Collection<int, FundTransfer>}
     */
    public function forBatch(Batch $batch): array
    {
        $history = $this->transfersForBatch($batch->getKey());
        $sent = $history->filter(fn (FundTransfer $transfer): bool => $this->matches(
            $transfer->direction,
            FundTransferDirection::batchOutflows(),
        ));
        $incoming = $history->filter(fn (FundTransfer $transfer): bool => $this->matches(
            $transfer->direction,
            FundTransferDirection::batchInflows(),
        ));

        $statuses = FundTransferStatus::countedInBalances();
        $collected = $this->collectedFor($batch);
        $handedOver = $this->sumStatuses($sent, $statuses);
        $received = $this->sumStatuses($incoming, $statuses);
        $inHand = round($collected + $received - $handedOver, 2);
        $reserve = $this->reserves->forBatch($batch);

        return [
            'collected' => $collected,
            'handedOver' => $handedOver,
            'received' => $received,
            'pending' => $this->sum($sent, FundTransferStatus::Pending),
            'incomingPending' => $this->sum($incoming, FundTransferStatus::Pending),
            'inHand' => $inHand,
            'reserve' => $reserve,
            'usableInHand' => round(max(0.0, $inHand - $reserve), 2),
            'history' => $history,
            'sent' => $sent->values(),
            'incoming' => $incoming->values(),
        ];
    }

    /**
     * Add handover columns to the global batch breakdown and collect pending handovers.
     *
     * @param  SupportCollection<int, array<string, mixed>>  $batchRows
     * @return array{batches: SupportCollection<int, array<string, mixed>>, totals: array{handedOver: float, pending: float, inHand: float, reserve: float, usableInHand: float, withMain: float, usableWithMain: float, withOrganisers: float, usableWithOrganisers: float, pendingToMain: float, toBeCollected: float, returned: float, receivedByMain: float, receivedFromBatches: float, sentFromMain: float}, pending: Collection<int, FundTransfer>, pendingToMain: SupportCollection<int, FundTransfer>, incoming: Collection<int, FundTransfer>, outgoing: Collection<int, FundTransfer>, history: Collection<int, FundTransfer>, receivedByBatch: SupportCollection<int, float>, organiserCashByActivity: SupportCollection<int, float>}
     */
    public function overview(SupportCollection $batchRows): array
    {
        $transfers = FundTransfer::query()
            ->get(['id', 'batch_id', 'activity_id', 'direction', 'status', 'amount']);

        $batches = $batchRows
            ->map(function (array $row) use ($transfers): array {
                $batchId = $row['batchId'] ?? null;
                $statuses = FundTransferStatus::countedInBalances();
                $batchTransfers = $batchId === null ? collect() : $transfers->where('batch_id', $batchId);
                $handedOver = $this->sumStatuses($batchTransfers, $statuses, FundTransferDirection::batchOutflows());
                $received = $this->sumStatuses($batchTransfers, $statuses, FundTransferDirection::batchInflows());
                $inHand = round((float) $row['collected'] + $received - $handedOver, 2);
                $reserve = $this->reserves->forBatchId($batchId);

                return [
                    ...$row,
                    'handedOver' => $handedOver,
                    'received' => $received,
                    'pendingHandover' => $this->sum($batchTransfers, FundTransferStatus::Pending, FundTransferDirection::batchOutflows()),
                    'incomingPending' => $this->sum($batchTransfers, FundTransferStatus::Pending, FundTransferDirection::batchInflows()),
                    'inHand' => $inHand,
                    'reserve' => $reserve,
                    'usableInHand' => round(max(0.0, $inHand - $reserve), 2),
                ];
            })
            ->values();

        $withMain = $this->mainBalanceInHand($transfers);
        $organiserCashByActivity = $this->organiserCashByActivity($transfers);
        $withOrganisers = round((float) $organiserCashByActivity->sum(), 2);
        $mainReserve = $this->reserves->forMain();
        $organiserReserve = $this->reserves->forOrganisers();
        $pendingToMain = $this->pendingTransfers()
            ->filter(fn (FundTransfer $transfer): bool => $this->matches($transfer->direction, FundTransferDirection::mainInflows()))
            ->values();
        $pendingToMainAmount = round((float) $pendingToMain->sum('amount'), 2);
        $receivedByMain = $this->sumStatuses($transfers, FundTransferStatus::countedInBalances(), FundTransferDirection::mainInflows());
        $receivedFromBatches = $this->sum($transfers, FundTransferStatus::Confirmed, [FundTransferDirection::BatchToMain]);
        $receivedByBatch = $transfers
            ->where('direction', FundTransferDirection::BatchToMain)
            ->where('status', FundTransferStatus::Confirmed)
            ->groupBy('batch_id')
            ->map(fn (SupportCollection $rows): float => round((float) $rows->sum('amount'), 2));
        $sentFromMain = $this->sum($transfers, FundTransferStatus::Confirmed, FundTransferDirection::mainOutflows());
        $inHand = round((float) $batches->sum('inHand'), 2);

        return [
            'batches' => $batches,
            'totals' => [
                'handedOver' => round((float) $batches->sum('handedOver'), 2),
                'pending' => round((float) $batches->sum('pendingHandover'), 2),
                'inHand' => $inHand,
                'reserve' => $this->reserves->total(),
                'usableInHand' => round((float) $batches->sum('usableInHand'), 2),
                'withMain' => $withMain,
                'usableWithMain' => round(max(0.0, $withMain - $mainReserve), 2),
                'withOrganisers' => $withOrganisers,
                'usableWithOrganisers' => round(max(0.0, $withOrganisers - $organiserReserve), 2),
                'pendingToMain' => $pendingToMainAmount,
                'toBeCollected' => round($inHand + $withOrganisers + $pendingToMainAmount, 2),
                'returned' => $this->returnedTotal($transfers),
                'receivedByMain' => $receivedByMain,
                'receivedFromBatches' => $receivedFromBatches,
                'sentFromMain' => $sentFromMain,
            ],
            'pending' => $this->pendingTransfers(),
            'pendingToMain' => $pendingToMain,
            'incoming' => $this->transfersFor(FundTransferDirection::mainInflows()),
            'outgoing' => $this->transfersFor(FundTransferDirection::mainOutflows()),
            'history' => $this->allTransfers(),
            'receivedByBatch' => $receivedByBatch,
            'organiserCashByActivity' => $organiserCashByActivity,
        ];
    }

    /**
     * @return array{received: float, returned: float, spent: float, available: float, reserve: float, usable: float, history: Collection<int, FundTransfer>}
     */
    public function forActivity(Activity $activity, ?User $organiser = null): array
    {
        [$received, $returned, $spent] = $this->activityAmounts($activity, $organiser);
        $available = round(max(0.0, $received - $returned - $spent), 2);
        $reserve = $this->reserves->forActivity($activity, $organiser);

        return [
            'received' => $received,
            'returned' => $returned,
            'spent' => $spent,
            'available' => $available,
            'reserve' => $reserve,
            'usable' => round(max(0.0, $available - $reserve), 2),
            'history' => $this->transfersForActivity($activity->getKey(), $organiser),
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

    public function destinationFor(FundTransfer $fundTransfer, User $actor): string
    {
        $direction = $fundTransfer->wasSentBy($actor) ? 'send' : 'receive';
        $batchId = $fundTransfer->batch_id ?? ($actor->activeIsBatchScoped() ? $actor->batch_id : null);

        $duty = $actor->activeDuty();

        if ($duty === Duty::BatchTreasurer && $batchId !== null) {
            return route('treasury.batches.show', [
                'batch' => $batchId,
                'section' => 'handovers',
                'direction' => $direction,
            ]);
        }

        if ($duty === Duty::MainTreasurer) {
            return route('treasury.index', ['section' => 'handovers', 'direction' => $direction]);
        }

        if ($duty === Duty::Organiser) {
            return $fundTransfer->activity_id !== null
                ? route('operations.activities.show', $fundTransfer->activity_id)
                : route('operations.activities.index');
        }

        if ($actor->isBatchScoped() && $batchId !== null) {
            return route('treasury.batches.show', [
                'batch' => $batchId,
                'section' => 'handovers',
                'direction' => $direction,
            ]);
        }

        if ($actor->isMainTreasurer()) {
            return route('treasury.index', ['section' => 'handovers', 'direction' => $direction]);
        }

        if ($actor->isSuperAdmin()) {
            if ($batchId !== null && ! $this->matches($fundTransfer->direction, FundTransferDirection::mainOutflows())) {
                return route('treasury.batches.show', [
                    'batch' => $batchId,
                    'section' => 'handovers',
                    'direction' => $direction,
                ]);
            }

            return route('treasury.index', ['section' => 'handovers', 'direction' => $direction]);
        }

        if ($fundTransfer->activity_id !== null) {
            return route('operations.activities.show', $fundTransfer->activity_id);
        }

        return route('operations.activities.index');
    }

    public function canView(User $user, FundTransfer $fundTransfer): bool
    {
        if ($user->isSuperAdmin() || $user->isMainTreasurer()) {
            return true;
        }

        if ($user->isBatchScoped()) {
            return $fundTransfer->batch_id !== null
                && $fundTransfer->batch_id === $user->batch_id;
        }

        if ($fundTransfer->from_user_id === $user->getKey()
            || $fundTransfer->to_user_id === $user->getKey()) {
            return true;
        }

        if ($fundTransfer->activity_id === null) {
            return false;
        }

        return $fundTransfer->activity()
            ->whereHas('organisers', fn (Builder $organisers) => $organisers->whereKey($user->getKey()))
            ->exists();
    }

    public function usableBalanceInHand(Batch $batch): float
    {
        return round(max(0.0, $this->balanceInHand($batch) - $this->reserves->forBatch($batch)), 2);
    }

    public function mainBalanceInHand(?Collection $transfers = null): float
    {
        $transfers ??= FundTransfer::query()
            ->get(['id', 'batch_id', 'activity_id', 'direction', 'status', 'amount']);

        $statuses = FundTransferStatus::countedInBalances();
        $incoming = $this->sumStatuses($transfers, $statuses, FundTransferDirection::mainInflows());
        $outgoing = $this->sumStatuses($transfers, $statuses, FundTransferDirection::mainOutflows());

        return round($incoming - $outgoing, 2);
    }

    public function usableMainBalanceInHand(): float
    {
        return round(max(0.0, $this->mainBalanceInHand() - $this->reserves->forMain()), 2);
    }

    /**
     * Budget left for an activity after money sent to it and money returned from it.
     *
     * Pending transfers count because the money has already moved. The budget is
     * shared between every organiser of the activity.
     */
    public function remainingActivityBudget(Activity $activity): float
    {
        $statuses = FundTransferStatus::countedInBalanceValues();

        $sent = (float) FundTransfer::query()
            ->where('activity_id', $activity->getKey())
            ->whereIn('status', $statuses)
            ->whereIn('direction', $this->directionValues(FundTransferDirection::organiserInflows()))
            ->sum('amount');

        $returned = (float) FundTransfer::query()
            ->where('activity_id', $activity->getKey())
            ->whereIn('status', $statuses)
            ->whereIn('direction', $this->directionValues(FundTransferDirection::organiserOutflows()))
            ->sum('amount');

        return round(max(0.0, (float) $activity->budget_amount - $sent + $returned), 2);
    }

    /**
     * Cash held by the given user, based on their roles. Display-only; the ledger
     * is not changed. Reserves are already netted out of each usable figure.
     *
     * @return array{total: float, gross?: float, reserve?: float, available?: float, parts: array<int, array{label: string, amount: float}>}
     */
    public function cashHeldBy(User $user): array
    {
        $duty = $user->activeDuty();
        $isMainDuty = $duty === Duty::MainTreasurer || ($duty === null && $user->isMainTreasurer());

        if ($isMainDuty) {
            $gross = $this->mainBalanceInHand();
            $reserve = $this->reserves->forMain();
            $available = round(max(0.0, $gross - $reserve), 2);

            return [
                'total' => $available,
                'gross' => $gross,
                'reserve' => $reserve,
                'available' => $available,
                'parts' => [['label' => 'Main Treasury', 'amount' => $gross]],
            ];
        }

        $includeBatch = $duty === Duty::BatchTreasurer || ($duty === null && $user->isBatchTreasurer());
        $includeActivities = $duty === Duty::Organiser || ($duty === null && $user->organisedActivities()->exists());

        $parts = [];

        if ($includeBatch && $user->batch !== null) {
            $batchData = $this->forBatch($user->batch);

            $parts[] = [
                'label' => 'Batch '.$user->batch->name,
                'amount' => $batchData['usableInHand'],
            ];
        }

        if ($includeActivities) {
            foreach ($user->organisedActivities as $activity) {
                $activityData = $this->forActivity($activity, $user);

                $parts[] = [
                    'label' => $activity->name,
                    'amount' => $activityData['usable'],
                ];
            }
        }

        $total = round(array_sum(array_column($parts, 'amount')), 2);

        return [
            'total' => $total,
            'parts' => $parts,
        ];
    }

    /**
     * Record the treasury handover that covers an activity payment the
     * activity cannot pay from its own funds. The payment itself is recorded
     * separately; this only moves money between holders so cash balances
     * follow the spending. Nothing is recorded when the activity can pay.
     */
    public function fundActivityExpense(
        Activity $activity,
        User $recorder,
        float $amount,
        DateTimeInterface $paidAt,
        ?string $note = null,
    ): ?FundTransfer {
        $balance = $this->activityBalance($activity);
        $shortfall = round(max(0.0, $amount - max(0.0, $balance)), 2);

        if ($shortfall <= 0.0) {
            return null;
        }

        $source = $this->fundingSourceFor($recorder);

        if ($source === null) {
            throw ValidationException::withMessages([
                'amount' => 'This activity has no money left and you hold no treasury to cover it. Transfer money to this activity first.',
            ]);
        }

        [$from, $direction, $batch] = $source;

        if ($shortfall > $this->remainingActivityBudget($activity)) {
            throw ValidationException::withMessages([
                'amount' => 'This amount is more than the remaining budget for this activity.',
            ]);
        }

        if ($direction === FundTransferDirection::MainToOrganiser && $shortfall > $this->usableMainBalanceInHand()) {
            throw ValidationException::withMessages([
                'amount' => 'This amount is more than the Main Treasury balance in hand.',
            ]);
        }

        if ($direction === FundTransferDirection::BatchToOrganiser && $batch !== null && $shortfall > $this->usableBalanceInHand($batch)) {
            throw ValidationException::withMessages([
                'amount' => 'This amount is more than the batch balance in hand.',
            ]);
        }

        $to = $this->activityHolder($activity, $recorder);

        return FundTransfer::query()->create([
            'batch_id' => $batch?->getKey(),
            'activity_id' => $activity->getKey(),
            'direction' => $direction,
            'from_user_id' => $from->getKey(),
            'to_user_id' => $to->getKey(),
            'from_user_name' => $from->name,
            'to_user_name' => $to->name,
            'amount' => $shortfall,
            'method' => FundTransferMethod::Cash,
            'reference' => null,
            'receipt_path' => null,
            'note' => $note ?? 'Auto-funded from '.($batch?->name ?? 'Main Treasury').' for an activity payment.',
            'handed_over_at' => $paidAt->format('Y-m-d'),
            'status' => FundTransferStatus::Confirmed,
            'confirmed_by' => $recorder->getKey(),
            'confirmed_at' => now(),
        ]);
    }

    /**
     * The treasury the recorder can fund an activity from, if any.
     *
     * @return array{0: User, 1: FundTransferDirection, 2: ?Batch}|null
     */
    private function fundingSourceFor(User $recorder): ?array
    {
        if ($recorder->isMainTreasurer()) {
            return [$recorder, FundTransferDirection::MainToOrganiser, null];
        }

        if ($recorder->isBatchTreasurer() && $recorder->batch !== null) {
            return [$recorder, FundTransferDirection::BatchToOrganiser, $recorder->batch];
        }

        return null;
    }

    /**
     * The organiser who holds money paid into the activity.
     */
    private function activityHolder(Activity $activity, User $recorder): User
    {
        if ($activity->hasOrganiser($recorder)) {
            return $recorder;
        }

        return $activity->organisers()->orderBy('users.id')->first() ?? $recorder;
    }

    /**
     * Money the activity still holds. Unlike {@see availableForActivity()}
     * this can be negative when payments were made without funding.
     */
    public function activityBalance(Activity $activity, ?User $organiser = null): float
    {
        [$received, $returned, $spent] = $this->activityAmounts($activity, $organiser);

        return round($received - $returned - $spent, 2);
    }

    public function availableForActivity(Activity $activity, ?User $organiser = null): float
    {
        return round(max(0.0, $this->activityBalance($activity, $organiser)), 2);
    }

    public function usableForActivity(Activity $activity, ?User $organiser = null): float
    {
        return round(max(0.0, $this->availableForActivity($activity, $organiser) - $this->reserves->forActivity($activity, $organiser)), 2);
    }

    public function returnedTotal(?Collection $transfers = null): float
    {
        $transfers ??= $this->transfersFor(FundTransferDirection::organiserOutflows());

        return $this->sum($transfers, FundTransferStatus::Confirmed, FundTransferDirection::organiserOutflows());
    }

    /**
     * @return Collection<int, FundTransfer>
     */
    private function pendingTransfers(): Collection
    {
        return $this->transferQuery()
            ->where('status', FundTransferStatus::Pending)
            ->orderBy('handed_over_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, FundTransfer>
     */
    private function allTransfers(): Collection
    {
        return $this->transferQuery()
            ->orderByDesc('handed_over_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array<int, FundTransferDirection>  $directions
     * @return Collection<int, FundTransfer>
     */
    private function transfersFor(array $directions): Collection
    {
        return $this->transferQuery()
            ->whereIn('direction', $this->directionValues($directions))
            ->orderByDesc('handed_over_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return Collection<int, FundTransfer>
     */
    private function transfersForBatch(int $batchId): Collection
    {
        return $this->transferQuery()
            ->where('batch_id', $batchId)
            ->orderByDesc('handed_over_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return Collection<int, FundTransfer>
     */
    private function transfersForActivity(int $activityId, ?User $organiser = null): Collection
    {
        return $this->transferQuery()
            ->where('activity_id', $activityId)
            ->when($organiser !== null, function (Builder $query) use ($organiser): void {
                $query->where(function (Builder $involvingOrganiser) use ($organiser): void {
                    $involvingOrganiser
                        ->where('from_user_id', $organiser->getKey())
                        ->orWhere('to_user_id', $organiser->getKey());
                });
            })
            ->orderByDesc('handed_over_at')
            ->orderByDesc('id')
            ->get();
    }

    private function transferQuery(): Builder
    {
        return FundTransfer::query()->with([
            'batch:id,name',
            'activity:id,name',
            'fromUser:id,name',
            'toUser:id,name',
            'confirmedBy:id,name',
        ]);
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private function activityAmounts(Activity $activity, ?User $organiser): array
    {
        $transfers = FundTransfer::query()
            ->where('activity_id', $activity->getKey())
            ->whereIn('status', FundTransferStatus::countedInBalanceValues())
            ->get(['direction', 'amount', 'from_user_id', 'to_user_id']);

        $received = $transfers
            ->filter(fn (FundTransfer $transfer): bool => $this->matches($transfer->direction, FundTransferDirection::organiserInflows())
                && ($organiser === null || $transfer->to_user_id === $organiser->getKey()))
            ->sum('amount');
        $returned = $transfers
            ->filter(fn (FundTransfer $transfer): bool => $this->matches($transfer->direction, FundTransferDirection::organiserOutflows())
                && ($organiser === null || $transfer->from_user_id === $organiser->getKey()))
            ->sum('amount');
        $spent = $activity->paidAmount();

        return [
            round((float) $received, 2),
            round((float) $returned, 2),
            round($spent, 2),
        ];
    }

    /**
     * @param  Collection<int, FundTransfer>  $transfers
     * @return SupportCollection<int, float>
     */
    private function organiserCashByActivity(Collection $transfers): SupportCollection
    {
        $activityIds = $transfers->pluck('activity_id')->filter()->unique();
        $activities = Activity::query()
            ->whereIn('id', $activityIds)
            ->whereNotNull('completed_at')
            ->withSum('expenses', 'amount')
            ->get(['id']);

        return $activities
            ->mapWithKeys(function (Activity $activity) use ($transfers): array {
                $activityTransfers = $transfers->where('activity_id', $activity->getKey());
                $statuses = FundTransferStatus::countedInBalances();
                $received = $this->sumStatuses($activityTransfers, $statuses, FundTransferDirection::organiserInflows());
                $returned = $this->sumStatuses($activityTransfers, $statuses, FundTransferDirection::organiserOutflows());
                $spent = (float) ($activity->getAttribute('expenses_sum_amount') ?? 0);

                return [$activity->getKey() => round(max(0.0, $received - $returned - $spent), 2)];
            })
            ->filter(fn (float $held): bool => $held > 0.0);
    }

    /**
     * @param  SupportCollection<int, FundTransfer>  $transfers
     * @param  array<int, FundTransferDirection>  $directions
     */
    private function sum(SupportCollection $transfers, FundTransferStatus $status, ?array $directions = null): float
    {
        return $this->sumStatuses($transfers, [$status], $directions);
    }

    /**
     * @param  SupportCollection<int, FundTransfer>  $transfers
     * @param  array<int, FundTransferStatus>  $statuses
     * @param  array<int, FundTransferDirection>|null  $directions
     */
    private function sumStatuses(SupportCollection $transfers, array $statuses, ?array $directions = null): float
    {
        return round((float) $transfers
            ->filter(fn (FundTransfer $transfer): bool => in_array($transfer->status, $statuses, true)
                && ($directions === null || $this->matches($transfer->direction, $directions)))
            ->sum('amount'), 2);
    }

    private function matches(?FundTransferDirection $direction, array $directions): bool
    {
        return $direction !== null && in_array($direction, $directions, true);
    }

    /**
     * @param  array<int, FundTransferDirection>  $directions
     * @return array<int, string>
     */
    private function directionValues(array $directions): array
    {
        return array_map(static fn (FundTransferDirection $direction): string => $direction->value, $directions);
    }

    private function batchDirectionFor(User $to, ?Activity $activity): FundTransferDirection
    {
        if ($to->isMainTreasurer()) {
            return FundTransferDirection::BatchToMain;
        }

        if (! $to->organisedActivities()->exists()) {
            throw ValidationException::withMessages([
                'to_user_id' => 'Choose the Main Treasurer or an organiser.',
            ]);
        }

        if ($activity === null || ! $activity->hasOrganiser($to)) {
            throw ValidationException::withMessages([
                'activity_id' => 'Choose an activity that this organiser is organising.',
            ]);
        }

        return FundTransferDirection::BatchToOrganiser;
    }

    /**
     * @param  array{batchId: ?int, activityId: ?int, direction: FundTransferDirection, from: User, to: User, amount: float, method: FundTransferMethod, reference: ?string, receiptKey: ?string, note: ?string, handedOverAt: DateTimeInterface}  $data
     */
    private function recordTransfer(array $data): FundTransfer
    {
        $receiptPath = $data['receiptKey'] === null
            ? null
            : $this->receipts->storeFromKey($data['receiptKey']);

        try {
            return FundTransfer::query()->create([
                'batch_id' => $data['batchId'],
                'activity_id' => $data['activityId'],
                'direction' => $data['direction'],
                'from_user_id' => $data['from']->getKey(),
                'to_user_id' => $data['to']->getKey(),
                'from_user_name' => $data['from']->name,
                'to_user_name' => $data['to']->name,
                'amount' => $data['amount'],
                'method' => $data['method'],
                'reference' => $data['reference'],
                'receipt_path' => $receiptPath,
                'note' => $data['note'],
                'handed_over_at' => $data['handedOverAt']->format('Y-m-d'),
                'status' => FundTransferStatus::Pending,
            ]);
        } catch (Throwable $exception) {
            $this->receipts->delete($receiptPath);

            throw $exception;
        }
    }

    private function balanceInHand(Batch $batch): float
    {
        $statuses = FundTransferStatus::countedInBalanceValues();
        $collected = $this->collectedFor($batch);
        $handedOver = (float) FundTransfer::query()
            ->where('batch_id', $batch->getKey())
            ->whereIn('status', $statuses)
            ->whereIn('direction', $this->directionValues(FundTransferDirection::batchOutflows()))
            ->sum('amount');
        $received = (float) FundTransfer::query()
            ->where('batch_id', $batch->getKey())
            ->whereIn('status', $statuses)
            ->whereIn('direction', $this->directionValues(FundTransferDirection::batchInflows()))
            ->sum('amount');

        return round($collected + $received - $handedOver, 2);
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
