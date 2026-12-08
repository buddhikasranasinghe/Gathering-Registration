<?php

declare(strict_types=1);

namespace App\Operations\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\Duty;
use App\Identity\Entities\User;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityDocument;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Entities\Vendor;
use App\Operations\IO\Http\Requests\StoreActivityRequest;
use App\Operations\IO\Http\Requests\UpdateActivityRequest;
use App\Operations\UseCases\AssignActivityOrganisersUseCase;
use App\Operations\UseCases\CreateActivityUseCase;
use App\Operations\UseCases\Requests\AssignActivityOrganisersRequest as AssignOrganisers;
use App\Operations\UseCases\Requests\CreateActivityRequest as CreateActivity;
use App\Operations\UseCases\Requests\SaveActivityVendorRequest as SaveActivityVendor;
use App\Operations\UseCases\Requests\UpdateActivityRequest as UpdateActivity;
use App\Operations\UseCases\SaveActivityVendorUseCase;
use App\Operations\UseCases\UpdateActivityUseCase;
use App\Participation\Services\FundTransferService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class ActivityController extends Controller
{
    public function index(Request $request, FundTransferService $transfers): View
    {
        $user = $request->user();

        abort_unless($user->activeCanAccessOperations(), 403);

        $canManage = $user->activeCanManageOperations();

        $activities = Activity::query()
            ->with(['vendor', 'organisers:id'])
            ->withSum('expenses', 'amount')
            ->withCount(['expenses', 'organisers'])
            ->when(
                ! $canManage,
                fn (Builder $query) => $query->whereHas(
                    'organisers',
                    fn (Builder $organisers) => $organisers->whereKey($user->getKey()),
                ),
            )
            ->orderByRaw('scheduled_at IS NULL')
            ->orderBy('scheduled_at')
            ->orderBy('name')
            ->get();

        return view('operations.activities.index', [
            'activities' => $activities,
            'canManage' => $canManage,
            'users' => $canManage ? $this->assignableUsers() : collect(),
            'vendors' => $canManage ? $this->vendors() : collect(),
            'incomingTransfers' => $transfers->pendingFor($user),
        ]);
    }

    public function create(): View
    {
        abort_unless(request()->user()->activeCanManageOperations(), 403);

        return view('operations.activities.create', [
            'users' => $this->assignableUsers(),
            'vendors' => $this->vendors(),
        ]);
    }

    public function store(
        StoreActivityRequest $request,
        SaveActivityVendorUseCase $saveActivityVendor,
        CreateActivityUseCase $createActivity,
        AssignActivityOrganisersUseCase $assignOrganisers,
    ): RedirectResponse {
        $vendor = $saveActivityVendor->handle($this->activityVendorRequest($request));

        $activity = $createActivity->handle(new CreateActivity(
            name: $request->string('name')->toString(),
            scheduledAt: $request->date('scheduled_at'),
            budgetAmount: (float) $request->input('budget_amount'),
            agreedAmount: $this->nullableFloat($request->input('agreed_amount')),
            vendorId: $vendor?->getKey(),
            notes: $this->nullableString($request->input('notes')),
            createdBy: $request->user()->getKey(),
        ));

        $assignOrganisers->handle(new AssignOrganisers(
            activity: $activity,
            organiserIds: array_map('intval', (array) $request->input('organiser_ids', [])),
            assignedBy: $request->user()->getKey(),
        ));

        return redirect()
            ->route('operations.activities.show', $activity)
            ->with('status', $activity->name.' was created.');
    }

    public function show(Request $request, Activity $activity, FundTransferService $transfers): View
    {
        $user = $request->user();

        abort_unless($user->activeCanWorkOnActivity($activity), 403);

        $activity->load([
            'vendor',
            'organisers.batch:id,name',
            'organisers.roles:id,name',
            'expenses.recordedBy',
            'expenses.updatedBy',
            'expenses.documents',
            'documents.uploadedBy',
        ]);

        $activityFunds = $transfers->forActivity(
            $activity,
            $user->activeCanManageOperations() ? null : $user,
        );

        return view('operations.activities.show', [
            'activity' => $activity,
            'tab' => $this->tab($request),
            'edit' => $request->boolean('edit'),
            'paymentHistory' => $this->paymentHistory($activity),
            'documentSizes' => $activity->documents
                ->whereNull('activity_expense_id')
                ->mapWithKeys(fn (ActivityDocument $document): array => [
                    $document->getKey() => $this->documentSize($document),
                ]),
            'canManage' => $user->activeCanManageOperations(),
            'canEditPayments' => $user->activeCanWorkOnActivity($activity),
            'users' => $user->activeCanManageOperations() ? $this->assignableUsers() : collect(),
            'vendors' => $user->activeCanManageOperations() ? $this->vendors() : collect(),
            'activityFunds' => $activityFunds,
            'returnRecipients' => $transfers->returnRecipients()
                ->reject(fn (User $recipient): bool => $recipient->is($user) && $user->activeDuty() !== Duty::Organiser)
                ->values(),
        ]);
    }

    public function update(
        UpdateActivityRequest $request,
        Activity $activity,
        SaveActivityVendorUseCase $saveActivityVendor,
        UpdateActivityUseCase $updateActivity,
        AssignActivityOrganisersUseCase $assignOrganisers,
    ): RedirectResponse {
        $vendor = $saveActivityVendor->handle($this->activityVendorRequest($request));

        $updateActivity->handle(new UpdateActivity(
            activity: $activity,
            name: $request->string('name')->toString(),
            scheduledAt: $request->date('scheduled_at'),
            budgetAmount: (float) $request->input('budget_amount'),
            agreedAmount: $this->nullableFloat($request->input('agreed_amount')),
            vendorId: $vendor?->getKey(),
            notes: $this->nullableString($request->input('notes')),
        ));

        if ($request->boolean('organiser_ids_present')) {
            $assignOrganisers->handle(new AssignOrganisers(
                activity: $activity,
                organiserIds: array_map('intval', (array) $request->input('organiser_ids', [])),
                assignedBy: $request->user()->getKey(),
            ));
        }

        return redirect()
            ->route('operations.activities.show', $activity)
            ->with('status', $activity->name.' was updated.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function paymentHistory(Activity $activity): array
    {
        return $activity->expenses
            ->sortByDesc('paid_at')
            ->map(fn (ActivityExpense $expense): array => [
                'id' => $expense->getKey(),
                'date' => $expense->paid_at->format('j M Y'),
                'rawDate' => $expense->paid_at->toDateString(),
                'amount' => number_format((float) $expense->amount, 2),
                'rawAmount' => $expense->amount,
                'method' => $expense->method->label(),
                'methodValue' => $expense->method->value,
                'type' => $expense->kind->label(),
                'typeValue' => $expense->kind->value,
                'note' => $expense->note,
                'addedBy' => $expense->addedBy(),
                'updatedBy' => $expense->lastUpdatedBy() ?? '—',
                'attachments' => $expense->documents
                    ->map(fn (ActivityDocument $document): array => [
                        'name' => $document->displayName(),
                        'url' => route('operations.activities.documents.download', [$activity, $document]),
                        'downloadUrl' => route('operations.activities.documents.download', [$activity, $document, 'download' => 1]),
                        'pdfUrl' => route('operations.activities.documents.download', [$activity, $document]),
                        'deleteUrl' => route('operations.activities.documents.destroy', [$activity, $document]),
                        'kind' => $document->isImage() ? 'image' : 'pdf',
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, Vendor>
     */
    private function vendors(): Collection
    {
        return Vendor::query()->orderBy('name')->get();
    }

    private function tab(Request $request): string
    {
        $tab = $request->string('tab')->toString();

        return in_array($tab, ['overview', 'payments', 'documents'], true) ? $tab : 'overview';
    }

    private function documentSize(ActivityDocument $document): ?string
    {
        try {
            $bytes = Storage::disk($document->disk)->size($document->path);
        } catch (Throwable) {
            return null;
        }

        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return number_format($bytes / (1024 * 1024), 1).' MB';
    }

    /**
     * @return Collection<int, User>
     */
    private function assignableUsers(): Collection
    {
        return User::query()
            ->with(['roles:id,name', 'batch:id,name'])
            ->orderBy('name')
            ->get();
    }

    private function activityVendorRequest(Request $request): SaveActivityVendor
    {
        return new SaveActivityVendor(
            vendorId: $request->filled('vendor_id') ? (int) $request->input('vendor_id') : null,
            name: $this->nullableString($request->input('vendor.name')),
            contactName: $this->nullableString($request->input('vendor.contact_name')),
            phone: $this->nullableString($request->input('vendor.phone')),
            notes: $this->nullableString($request->input('vendor.notes')),
        );
    }

    private function nullableFloat(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
