@php
    $standaloneDocuments = $activity->documents->whereNull('activity_expense_id');
    $paid = $activity->paidAmount();
    $stillToPay = $activity->stillToPay();
@endphp

<x-layouts.app :title="$activity->name">
    <div class="mb-6">
        <a href="{{ route('operations.activities.index') }}" class="link text-sm">&larr; Back to activities</a>

        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="font-display text-3xl font-semibold tracking-tight text-slate-900 dark:text-white">{{ $activity->name }}</h1>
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
                    <x-ui.button :href="route('operations.activities.edit', $activity)" variant="secondary">Edit activity</x-ui.button>
                </div>
            @endif
        </div>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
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

    @if ($activity->notes)
        <x-ui.glass-card padding="p-5" class="mb-6">
            <p class="text-[0.65rem] font-semibold uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">Notes</p>
            <p class="mt-2 whitespace-pre-line text-sm text-slate-700 dark:text-slate-300">{{ $activity->notes }}</p>
        </x-ui.glass-card>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-payments.history
                :payments="$paymentHistory"
                :can-manage="$canEditPayments"
                :show-type="true"
                :show-note="true"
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
                <x-slot:footer>
                    <tr>
                        <td colspan="6" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Total paid</td>
                        <td class="px-4 py-3 text-right tabular-nums font-semibold text-slate-900 dark:text-white">{{ number_format($paid, 2) }}</td>
                    </tr>
                </x-slot:footer>
            </x-payments.history>

            <x-fund-transfers.list
                title="Money movements"
                :transfers="$activityFunds['history']"
                :show-direction="true"
                :show-actions="true"
                class="mb-6"
                empty-message="No money has been handed over for this activity yet."
            />

            <x-ui.glass-card title="Add a payment" subtitle="Log an advance, final payment or other expense." padding="p-5 sm:p-6">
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

                    <x-ui.button type="submit">Record payment</x-ui.button>
                </form>
            </x-ui.glass-card>
        </div>

        <div class="space-y-6">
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
                    <p class="mt-4 text-sm text-slate-600 dark:text-slate-400">
                        Mark the activity as completed before returning leftover money.
                    </p>
                @elseif ($returnRecipients->isEmpty())
                    <p class="mt-4 text-sm text-slate-600 dark:text-slate-400">
                        Add a Main Treasurer or batch treasurer before returning leftover money.
                    </p>
                @else
                    <div class="mt-4 border-t border-slate-200 pt-4 dark:border-white/10">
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
                @endif
            </x-ui.glass-card>

            <x-ui.glass-card title="Organisers" subtitle="People who can log payments for this activity." padding="p-5">
                @if ($activity->organisers->isEmpty())
                    <p class="text-sm text-slate-600 dark:text-slate-400">No organisers assigned yet.</p>
                @else
                    <ul class="space-y-2">
                        @foreach ($activity->organisers as $organiser)
                            <li class="flex items-center justify-between gap-2">
                                <span class="text-sm text-slate-700 dark:text-slate-300">{{ $organiser->displayName() }}</span>
                                @if ($organiser->batch)
                                    <x-ui.badge tone="violet">{{ $organiser->batch->name }}</x-ui.badge>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($canManage)
                    <form method="POST" action="{{ route('operations.activities.organisers.update', $activity) }}" class="mt-4 border-t border-slate-200 pt-4 dark:border-white/10">
                        @csrf
                        @method('PATCH')

                        <p class="label mb-2">Assign organisers</p>
                        <div class="max-h-56 space-y-2 overflow-y-auto pr-1">
                            @foreach ($users as $user)
                                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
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

                        <x-ui.button type="submit" size="sm" class="mt-3">Save organisers</x-ui.button>
                    </form>
                @endif
            </x-ui.glass-card>

            <x-ui.glass-card title="Documents" subtitle="Invoices, receipts and quotations kept for this activity." padding="p-5">
                @if ($standaloneDocuments->isEmpty())
                    <p class="text-sm text-slate-600 dark:text-slate-400">No separate documents uploaded.</p>
                @else
                    <ul class="space-y-2">
                        @foreach ($standaloneDocuments as $document)
                            <li class="flex items-start justify-between gap-2">
                                <div>
                                    <a href="{{ route('operations.activities.documents.download', [$activity, $document]) }}" target="_blank" rel="noopener" class="link text-sm">{{ $document->displayName() }}</a>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $document->created_at->format('d M Y') }}</p>
                                </div>
                                <form method="POST" action="{{ route('operations.activities.documents.destroy', [$activity, $document]) }}" onsubmit="return confirm('Delete this document?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="link text-xs text-rose-600 dark:text-rose-300">Delete</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <form method="POST" action="{{ route('operations.activities.documents.store', $activity) }}" class="mt-4 space-y-3 border-t border-slate-200 pt-4 dark:border-white/10">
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
    </div>

</x-layouts.app>
