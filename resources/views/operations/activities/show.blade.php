@php
    $standaloneDocuments = $activity->documents->whereNull('activity_expense_id');
    $paid = $activity->paidAmount();
    $stillToPay = $activity->stillToPay();
    $canReturnMoney = $activity->isCompleted() && $activityFunds['usable'] > 0;
    $returnHint = null;

    if (! $canReturnMoney) {
        if (! $activity->isCompleted()) {
            $returnHint = 'Available after the activity is marked as completed.';
        } elseif ($activityFunds['reserve'] > 0) {
            $returnHint = 'No leftover money to return. '.number_format($activityFunds['reserve'], 2).' is reserved for refunds.';
        } elseif ($activityFunds['received'] <= 0.0 && $activityFunds['spent'] > 0.0) {
            $returnHint = 'No leftover money to return. Expenses ('.number_format($activityFunds['spent'], 2).') exceed money received ('.number_format($activityFunds['received'], 2).').';
        } else {
            $returnHint = 'No leftover money to return.';
        }
    }
    $paymentFormOpen = $errors->any() && (old('kind') !== null || old('paid_at') !== null || old('document_keys') !== null);
    $returnFormOpen = $errors->any() && (old('handed_over_at') !== null || old('to_user_id') !== null || old('receipt_key') !== null || old('reference') !== null);
    $tabs = [
        ['key' => 'overview', 'label' => 'Overview', 'url' => route('operations.activities.show', ['activity' => $activity, 'tab' => 'overview'])],
        ['key' => 'payments', 'label' => 'Payments', 'url' => route('operations.activities.show', ['activity' => $activity, 'tab' => 'payments'])],
        ['key' => 'documents', 'label' => 'Documents', 'url' => route('operations.activities.show', ['activity' => $activity, 'tab' => 'documents'])],
    ];
@endphp

<x-layouts.app :title="$activity->name">
    <div class="mb-6">
        <a href="{{ route('operations.activities.index') }}" class="link text-sm">&larr; Back to activities</a>

        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="font-display text-3xl font-semibold tracking-tight text-slate-900 dark:text-white">{{ $activity->name }}</h1>

                <div class="mt-2 flex flex-wrap items-center gap-2">
                    @if ($activity->isCompleted())
                        <x-ui.badge tone="emerald">Completed</x-ui.badge>
                    @else
                        <x-ui.badge tone="neutral">Not completed</x-ui.badge>
                    @endif
                    @if ($activity->isOverBudget())
                        <x-ui.badge tone="rose">Over budget</x-ui.badge>
                    @elseif ($activity->agreed_amount !== null && $stillToPay === 0.0)
                        <x-ui.badge tone="emerald">Fully paid</x-ui.badge>
                    @endif
                </div>

                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                    {{ $activity->scheduled_at?->format('l, d M Y') ?? 'Schedule not set' }}
                    @if ($activity->vendor)
                        &middot; {{ $activity->vendor->name }}
                    @endif
                </p>
            </div>

            @if ($canManage)
                <div class="flex flex-wrap items-center gap-2">
                    <form method="POST" action="{{ route('operations.activities.completion.toggle', $activity) }}">
                        @csrf
                        @method('PATCH')
                        <x-ui.button type="submit" variant="secondary">
                            {{ $activity->isCompleted() ? 'Mark as not completed' : 'Mark as completed' }}
                        </x-ui.button>
                    </form>
                    <x-ui.button type="button" variant="secondary" data-slide-over-open="edit-activity">Edit activity</x-ui.button>
                </div>
            @endif
        </div>
    </div>

    <x-ui.section-tabs :tabs="$tabs" :active="$tab" id-prefix="activity" label="Activity sections" class="mb-6" />

    <div id="activity-panel-overview" role="tabpanel" aria-labelledby="activity-tab-overview" @if ($tab !== 'overview') hidden @endif>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.stat-card label="Allocated budget" :value="number_format((float) $activity->budget_amount, 2)" tone="violet" />
            <x-ui.stat-card label="Agreed amount" :value="$activity->agreed_amount !== null ? number_format((float) $activity->agreed_amount, 2) : 'Not set'" tone="sky" />
            <x-ui.stat-card label="Paid so far" :value="number_format($paid, 2)" tone="emerald" />
            <x-ui.stat-card
                label="Still to pay"
                :value="$stillToPay !== null ? number_format($stillToPay, 2) : number_format(max(0, $activity->budgetLeft()), 2)"
                :hint="$stillToPay !== null ? 'Against the agreed amount' : 'Budget remaining'"
                :tone="$activity->isOverBudget() ? 'rose' : 'amber'"
            />
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <x-ui.glass-card title="Activity money" subtitle="Money received, spent and returned for this activity." padding="p-5">
                <dl class="grid gap-3 sm:grid-cols-3">
                    <div class="glass-soft p-3">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Received</dt>
                        <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($activityFunds['received'], 2) }}</dd>
                    </div>
                    <div class="glass-soft p-3">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Returned</dt>
                        <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($activityFunds['returned'], 2) }}</dd>
                    </div>
                    <div class="glass-soft p-3">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Available to use</dt>
                        <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($activityFunds['usable'], 2) }}</dd>
                        @if ($activityFunds['reserve'] > 0)
                            <p class="mt-1 text-xs text-rose-600 dark:text-rose-300">{{ number_format($activityFunds['reserve'], 2) }} reserved for refund</p>
                        @endif
                    </div>
                </dl>

                @if (! $activity->isCompleted())
                    <p class="mt-4 text-sm text-slate-600 dark:text-slate-400">Mark the activity as completed before returning leftover money.</p>
                @elseif ($canReturnMoney)
                    <a href="{{ route('operations.activities.show', ['activity' => $activity, 'tab' => 'payments']) }}" class="link mt-4 inline-block text-sm">Return leftover money &rarr;</a>
                @else
                    <p class="mt-4 text-sm text-slate-600 dark:text-slate-400">There is no leftover money to return.</p>
                @endif
            </x-ui.glass-card>

            <x-ui.glass-card title="Organisers" subtitle="People who can log payments for this activity." padding="p-5">
                <x-slot:actions>
                    @if ($canManage && $users->isNotEmpty())
                        <details class="relative" data-organiser-picker>
                            <summary class="btn btn-secondary btn-sm cursor-pointer list-none [&::-webkit-details-marker]:hidden">+ Add organiser</summary>

                            <form method="POST" action="{{ route('operations.activities.organisers.update', $activity) }}" class="glass absolute right-0 z-20 mt-2 w-80 max-w-[calc(100vw-2rem)] p-3">
                                @csrf
                                @method('PATCH')

                                <p class="label mb-2">Assign organisers</p>
                                <input type="search" placeholder="Search organisers..." class="field mb-2" data-organiser-search aria-label="Search organisers">

                                <div class="max-h-56 space-y-2 overflow-y-auto pr-1">
                                    @foreach ($users as $user)
                                        <label
                                            class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"
                                            data-organiser-option
                                            data-search-text="{{ \Illuminate\Support\Str::lower($user->displayName().' '.($user->batch?->name ?? '')) }}"
                                        >
                                            <input
                                                type="checkbox"
                                                name="organiser_ids[]"
                                                value="{{ $user->id }}"
                                                @checked($activity->organisers->contains('id', $user->id))
                                                class="h-4 w-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500 dark:border-white/20 dark:bg-white/10"
                                            >
                                            <span>{{ $user->displayName() }}</span>
                                            @if ($user->batch)
                                                <x-ui.badge tone="violet" size="sm">{{ $user->batch->name }}</x-ui.badge>
                                            @endif
                                        </label>
                                    @endforeach
                                </div>

                                <x-ui.button type="submit" size="sm" class="mt-3 w-full">Save organisers</x-ui.button>
                            </form>
                        </details>
                    @endif
                </x-slot:actions>

                @if ($activity->organisers->isEmpty())
                    <p class="text-sm text-slate-600 dark:text-slate-400">No organisers assigned yet.</p>
                @else
                    <ul class="space-y-2">
                        @foreach ($activity->organisers as $organiser)
                            <li class="flex items-center justify-between gap-2 rounded-xl border border-slate-300/40 bg-white/40 px-3 py-2 dark:border-white/10 dark:bg-white/[0.03]">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span class="truncate text-sm text-slate-700 dark:text-slate-300">{{ $organiser->displayName() }}</span>
                                    @if ($organiser->batch)
                                        <x-ui.badge tone="violet" size="sm">{{ $organiser->batch->name }}</x-ui.badge>
                                    @endif
                                </div>

                                @if ($canManage)
                                    <form method="POST" action="{{ route('operations.activities.organisers.update', $activity) }}" onsubmit="return confirm('Remove this organiser?');">
                                        @csrf
                                        @method('PATCH')
                                        @foreach ($activity->organisers->reject(fn ($remaining) => $remaining->is($organiser)) as $remaining)
                                            <input type="hidden" name="organiser_ids[]" value="{{ $remaining->id }}">
                                        @endforeach
                                        <button
                                            type="submit"
                                            aria-label="Remove {{ $organiser->displayName() }}"
                                            title="Remove organiser"
                                            class="btn-icon-sm text-slate-400 hover:bg-rose-500/10 hover:text-rose-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:hover:text-rose-300"
                                        >
                                            <x-ui.icon name="close" class="h-3.5 w-3.5" />
                                        </button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.glass-card>
        </div>

        <x-ui.glass-card title="Notes" subtitle="Notes kept for this activity." padding="p-5" class="mt-6">
            @if ($activity->notes)
                <p class="whitespace-pre-line text-sm text-slate-700 dark:text-slate-300">{{ $activity->notes }}</p>
            @else
                <p class="text-sm text-slate-600 dark:text-slate-400">No notes yet.</p>
            @endif

            @if ($canManage)
                <button type="button" data-slide-over-open="edit-activity" class="link mt-3 inline-block text-xs">Edit notes &rarr;</button>
            @endif
        </x-ui.glass-card>
    </div>

    <div id="activity-panel-payments" role="tabpanel" aria-labelledby="activity-tab-payments" @if ($tab !== 'payments') hidden @endif class="space-y-6">
        <x-payments.history
            :payments="$paymentHistory"
            :can-manage="$canEditPayments"
            :show-type="true"
            :show-note="true"
            :show-count="false"
            update-route-template="{{ route('operations.activities.expenses.update', [$activity, '__PAYMENT__']) }}"
            delete-route-template="{{ route('operations.activities.expenses.destroy', [$activity, '__PAYMENT__']) }}"
            document-store-route-template="{{ route('operations.activities.documents.store', $activity) }}"
            document-upload-url="{{ route('operations.activities.documents.upload-url', $activity) }}"
            slip-accept="{{ \App\Operations\Services\ActivityDocumentStorage::ACCEPT }}"
            slip-help="JPG, PNG, HEIC, HEIF, or PDF up to 5 MB."
            slip-change-label="Add documents"
            slip-remove-label=""
            delete-description="This also removes the documents attached to this payment. This action cannot be undone."
        >
            <x-slot:actions>
                <x-ui.button type="button" size="sm" data-dialog-open="add-payment">+ Add payment</x-ui.button>
            </x-slot:actions>

            <x-slot:footer>
                <tr>
                    <td colspan="6" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Total paid</td>
                    <td class="px-4 py-3 text-right tabular-nums font-semibold text-slate-900 dark:text-white">{{ number_format($paid, 2) }}</td>
                </tr>
            </x-slot:footer>
        </x-payments.history>

        <div class="space-y-3">
            <div>
                @if ($canReturnMoney)
                    <x-ui.button type="button" variant="secondary" data-dialog-open="return-money">Return leftover money</x-ui.button>
                @else
                    <x-ui.button type="button" variant="secondary" disabled>Return leftover money</x-ui.button>
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ $returnHint }}</p>
                @endif
            </div>

            <x-fund-transfers.list
                title="Money movements"
                :transfers="$activityFunds['history']"
                :show-direction="true"
                :show-actions="true"
                empty-message="No money has been handed over for this activity yet."
            />
        </div>
    </div>

    <div id="activity-panel-documents" role="tabpanel" aria-labelledby="activity-tab-documents" @if ($tab !== 'documents') hidden @endif>
        <x-ui.glass-card title="Documents" subtitle="Invoices, receipts and quotations kept for this activity." padding="p-5 sm:p-6">
            @if ($standaloneDocuments->isEmpty())
                <p class="text-sm text-slate-600 dark:text-slate-400">No separate documents uploaded.</p>
            @else
                <ul class="space-y-2">
                    @foreach ($standaloneDocuments as $document)
                        <li class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-300/40 bg-white/40 px-4 py-3 dark:border-white/10 dark:bg-white/[0.03]">
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-violet-500/10 text-violet-600 dark:bg-violet-500/15 dark:text-violet-300">
                                    <x-ui.icon :name="$document->isPdf() ? 'file-text' : 'image'" class="h-5 w-5" />
                                </span>
                                <div class="min-w-0">
                                    <a href="{{ route('operations.activities.documents.download', [$activity, $document]) }}" target="_blank" rel="noopener" class="link block truncate text-sm">{{ $document->displayName() }}</a>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">
                                        {{ $documentSizes[$document->getKey()] ?? 'Unknown size' }} &middot; Uploaded {{ $document->created_at->format('d M Y') }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <a
                                    href="{{ route('operations.activities.documents.download', [$activity, $document]) }}"
                                    target="_blank"
                                    rel="noopener"
                                    aria-label="View {{ $document->displayName() }}"
                                    title="View document"
                                    class="btn-icon-sm text-slate-400 hover:bg-violet-500/10 hover:text-violet-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:hover:text-violet-300"
                                >
                                    <x-ui.icon name="eye" />
                                </a>

                                <form method="POST" action="{{ route('operations.activities.documents.destroy', [$activity, $document]) }}" onsubmit="return confirm('Delete this document?');">
                                    @csrf
                                    @method('DELETE')
                                    <button
                                        type="submit"
                                        aria-label="Delete {{ $document->displayName() }}"
                                        title="Delete document"
                                        class="btn-icon-sm text-slate-400 hover:bg-rose-500/10 hover:text-rose-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:hover:text-rose-300"
                                    >
                                        <x-ui.icon name="trash" />
                                    </button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif

            <form method="POST" action="{{ route('operations.activities.documents.store', $activity) }}" class="mt-5 space-y-3 border-t border-slate-200 pt-5 dark:border-white/10">
                @csrf

                <x-ui.file-upload
                    id="file"
                    name="file_key"
                    name-field="file_name"
                    label="File"
                    accept="{{ \App\Operations\Services\ActivityDocumentStorage::ACCEPT }}"
                    :max-bytes="5 * 1024 * 1024"
                    :upload-url="route('operations.activities.documents.upload-url', $activity)"
                    help="JPG, PNG, HEIC, HEIF, or PDF up to 5 MB."
                />

                @error('file_key')
                    <p class="text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                @enderror

                <x-ui.button type="submit" size="sm" variant="secondary">Upload document</x-ui.button>
            </form>
        </x-ui.glass-card>
    </div>

    <dialog
        id="add-payment"
        aria-labelledby="add-payment-title"
        class="dialog w-[min(40rem,calc(100vw-2rem))] max-h-[88vh]"
        @if ($paymentFormOpen) data-dialog-auto-open @endif
    >
        <div class="flex max-h-[88vh] flex-col">
            <div class="flex items-start justify-between gap-4 border-b border-slate-300/40 px-5 py-4 dark:border-white/10">
                <div>
                    <h2 id="add-payment-title" class="font-display text-lg font-semibold tracking-tight">Add a payment</h2>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Log an advance, final payment or other expense.</p>
                </div>

                <button
                    type="button"
                    data-dialog-close
                    aria-label="Close add payment"
                    class="btn-icon-sm text-slate-400 hover:bg-slate-500/10 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:hover:text-slate-200"
                >
                    <x-ui.icon name="close" />
                </button>
            </div>

            <div class="flex-1 overflow-y-auto px-5 py-4">
                @if ($paymentFormOpen)
                    <div class="mb-4 rounded-xl border border-rose-400/30 bg-rose-500/10 px-3.5 py-3 text-sm text-rose-800 dark:text-rose-200" role="alert">
                        <p class="font-semibold">Could not record payment</p>
                        <ul class="mt-1 list-inside list-disc space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('operations.activities.expenses.store', $activity) }}" class="space-y-4">
                    @csrf

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="amount" class="label">Amount</label>
                            <input id="amount" name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount') }}" required class="field mt-1.5" placeholder="0.00">
                            @error('amount')
                                <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="kind" class="label">Payment type</label>
                            <select id="kind" name="kind" required class="field mt-1.5">
                                @foreach (\App\Operations\Entities\ExpenseKind::cases() as $kind)
                                    <option value="{{ $kind->value }}" @selected(old('kind') === $kind->value)>{{ $kind->label() }}</option>
                                @endforeach
                            </select>
                            @error('kind')
                                <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="paid_at" class="label">Paid on</label>
                            <input id="paid_at" name="paid_at" type="date" value="{{ old('paid_at', now()->toDateString()) }}" required class="field mt-1.5">
                            @error('paid_at')
                                <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="method" class="label">Method</label>
                            <select id="method" name="method" required class="field mt-1.5">
                                @foreach (\App\Participation\Entities\PaymentMethod::cases() as $method)
                                    <option value="{{ $method->value }}" @selected(old('method') === $method->value)>{{ $method->label() }}</option>
                                @endforeach
                            </select>
                            @error('method')
                                <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label for="note" class="label">Note <span class="font-normal text-slate-500">(optional)</span></label>
                        <input id="note" name="note" type="text" value="{{ old('note') }}" maxlength="2000" class="field mt-1.5">
                        @error('note')
                            <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                        @enderror
                    </div>

                    <x-ui.file-upload
                        id="documents"
                        name="document_keys"
                        name-field="document_names"
                        label="Invoice, receipt or slip"
                        accept="{{ \App\Operations\Services\ActivityDocumentStorage::ACCEPT }}"
                        :multiple="true"
                        :max-files="10"
                        :max-bytes="5 * 1024 * 1024"
                        :upload-url="route('operations.activities.documents.upload-url', $activity)"
                        help="Optional, up to 10 files. JPG, PNG, HEIC, HEIF, or PDF up to 5 MB each."
                    />

                    @error('document_keys')
                        <p class="text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                    @enderror
                    @error('document_keys.*')
                        <p class="text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                    @enderror

                    <div class="border-t border-slate-300/40 pt-4 dark:border-white/10">
                        <x-ui.button type="submit" class="w-full">Record payment</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    </dialog>

    @if ($canReturnMoney)
        <dialog
            id="return-money"
            aria-labelledby="return-money-title"
            class="dialog w-[min(40rem,calc(100vw-2rem))] max-h-[88vh]"
            @if ($returnFormOpen) data-dialog-auto-open @endif
        >
            <div class="flex max-h-[88vh] flex-col">
                <div class="flex items-start justify-between gap-4 border-b border-slate-300/40 px-5 py-4 dark:border-white/10">
                    <div>
                        <h2 id="return-money-title" class="font-display text-lg font-semibold tracking-tight">Return leftover money</h2>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Hand over the remaining activity money to a treasurer.</p>
                    </div>

                    <button
                        type="button"
                        data-dialog-close
                        aria-label="Close return money"
                        class="btn-icon-sm text-slate-400 hover:bg-slate-500/10 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:hover:text-slate-200"
                    >
                        <x-ui.icon name="close" />
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-5 py-4">
                    <x-fund-transfers.send-form
                        :action="route('operations.activities.returns.store', $activity)"
                        :recipients="$returnRecipients"
                        :activities="null"
                        :available="$activityFunds['usable']"
                        :upload-url="route('operations.activities.returns.upload-url', $activity)"
                        id-prefix="activity-return"
                        recipient-label="Return to"
                        submit-label="Return leftover money"
                        empty-message="There are no treasurers available yet."
                    />
                </div>
            </div>
        </dialog>
    @endif

    @if ($canManage)
        <x-ui.slide-over
            id="edit-activity"
            title="Edit activity"
            description="Update the budget, agreed amount, vendor, schedule or organisers."
            :auto-open="$edit || old('_form') === 'activity-edit'"
        >
            <form id="edit-activity-form" method="POST" action="{{ route('operations.activities.update', $activity) }}" class="space-y-5">
                @csrf
                @method('PATCH')
                <input type="hidden" name="_form" value="activity-edit">
                @include('operations.activities._form', ['activity' => $activity])
            </form>

            <x-slot:footer>
                <div class="flex flex-wrap items-center justify-end gap-3">
                    <x-ui.button type="button" variant="ghost" data-slide-over-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" form="edit-activity-form">Save changes</x-ui.button>
                </div>
            </x-slot:footer>
        </x-ui.slide-over>
    @endif
</x-layouts.app>
