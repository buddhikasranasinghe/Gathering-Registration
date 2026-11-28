@props([
    'payments' => [],
    'canManage' => false,
    'updateRouteTemplate' => '#',
    'deleteRouteTemplate' => '#',
    'documentStoreRouteTemplate' => null,
    'showType' => false,
    'showNote' => false,
    'slipAccept' => '.pdf,.jpg,.jpeg,.png,.heic,.heif',
    'slipHelp' => 'JPG, PNG, HEIC, HEIF, or PDF up to 5 MB.',
    'slipChangeLabel' => 'Change slip',
    'slipRemoveLabel' => 'Remove slip',
    'deleteDescription' => 'This will permanently remove the payment and its uploaded slip. This action cannot be undone.',
])

@php
    $payments = collect($payments);
    $hasOldPayment = old('payment_id') !== null || old('expense_id') !== null;
    $hasSlipError = $errors->has('slip')
        || $errors->has('file')
        || $errors->has('documents')
        || $errors->has('documents.*');
    $columnCount = 6 + ($showType ? 1 : 0);
@endphp

<section {{ $attributes->merge(['class' => 'glass overflow-hidden']) }}>
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-300/40 p-4 dark:border-white/10 sm:p-5">
        <h2 class="font-display text-lg font-semibold tracking-tight text-slate-900 dark:text-white">Payment history</h2>
        <span class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ $payments->count() }} {{ \Illuminate\Support\Str::plural('payment', $payments->count()) }}</span>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
            <thead class="table-head">
                <tr>
                    <th scope="col" class="px-4 py-3">Date</th>
                    <th scope="col" class="px-4 py-3">Amount</th>
                    @if ($showType)
                        <th scope="col" class="px-4 py-3">Type</th>
                    @endif
                    <th scope="col" class="px-4 py-3">Method</th>
                    <th scope="col" class="px-4 py-3">Added by</th>
                    <th scope="col" class="px-4 py-3">Slip</th>
                    <th scope="col" class="px-4 py-3"><span class="sr-only">Details</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-300/30 dark:divide-white/5">
                @forelse ($payments as $payment)
                    @php
                        $attachments = collect($payment['attachments'] ?? []);
                        $primaryAttachment = $attachments->first();
                        $hasSlip = $attachments->isNotEmpty();
                        $paymentId = (string) $payment['id'];
                        $paymentHasOld = (string) old('payment_id') === $paymentId
                            || (string) old('expense_id') === $paymentId;
                        $encodedAttachments = json_encode(
                            $attachments->values()->all(),
                            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
                        );
                    @endphp
                    <tr
                        class="table-row cursor-pointer"
                        tabindex="0"
                        role="button"
                        aria-label="Edit payment of {{ $payment['amount'] }} on {{ $payment['date'] }}"
                        data-payment-open
                        data-payment-open-error="{{ $paymentHasOld ? '1' : '0' }}"
                        data-payment-error-tab="{{ $paymentHasOld && $hasSlipError ? 'slip' : 'details' }}"
                        data-payment-id="{{ $payment['id'] }}"
                        data-payment-date="{{ $payment['date'] }}"
                        data-payment-raw-date="{{ $payment['rawDate'] }}"
                        data-payment-amount="{{ $payment['amount'] }}"
                        data-payment-raw-amount="{{ $payment['rawAmount'] }}"
                        data-payment-method="{{ $payment['method'] }}"
                        data-payment-method-value="{{ $payment['methodValue'] }}"
                        data-payment-type="{{ $payment['type'] ?? '' }}"
                        data-payment-type-value="{{ $payment['typeValue'] ?? '' }}"
                        data-payment-note="{{ $payment['note'] ?? '' }}"
                        data-payment-added-by="{{ $payment['addedBy'] }}"
                        data-payment-updated-by="{{ $payment['updatedBy'] ?? '—' }}"
                        data-payment-has-slip="{{ $hasSlip ? '1' : '0' }}"
                        data-payment-slip-kind="{{ $primaryAttachment['kind'] ?? 'pdf' }}"
                        data-payment-slip-name="{{ $primaryAttachment['name'] ?? '' }}"
                        data-payment-slip-url="{{ $primaryAttachment['url'] ?? '' }}"
                        data-payment-slip-pdf-url="{{ $primaryAttachment['pdfUrl'] ?? '' }}"
                        data-payment-download-url="{{ $primaryAttachment['downloadUrl'] ?? '' }}"
                        data-payment-attachments="{{ $encodedAttachments }}"
                        data-payment-old-amount="{{ $paymentHasOld ? old('amount') : '' }}"
                        data-payment-old-method="{{ $paymentHasOld ? old('method') : '' }}"
                        data-payment-old-date="{{ $paymentHasOld ? old('paid_at') : '' }}"
                        data-payment-old-kind="{{ $paymentHasOld ? old('kind') : '' }}"
                        data-payment-old-note="{{ $paymentHasOld ? old('note') : '' }}"
                        data-payment-old-remove-slip="{{ $paymentHasOld && old('remove_slip') ? '1' : '0' }}"
                    >
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $payment['date'] }}</td>
                        <td class="px-4 py-3 font-display font-semibold tabular-nums text-slate-900 dark:text-white">{{ $payment['amount'] }}</td>
                        @if ($showType)
                            <td class="px-4 py-3">
                                <x-ui.badge :tone="($payment['typeValue'] ?? '') === 'final' ? 'emerald' : 'neutral'">{{ $payment['type'] ?? '—' }}</x-ui.badge>
                            </td>
                        @endif
                        <td class="px-4 py-3"><x-ui.badge tone="neutral">{{ $payment['method'] }}</x-ui.badge></td>
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $payment['addedBy'] }}</td>
                        <td class="px-4 py-3">
                            @if ($hasSlip)
                                <span class="inline-flex items-center gap-1 text-xs font-medium text-violet-700 dark:text-violet-300">
                                    Available
                                    <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M9 12l2 2 4-4" />
                                    </svg>
                                </span>
                            @else
                                <span class="text-slate-400 dark:text-slate-500">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right text-slate-400 dark:text-slate-500">
                            <div class="flex items-center justify-end gap-1.5">
                                @if ($canManage)
                                    <button
                                        type="button"
                                        data-payment-delete
                                        aria-label="Delete payment of {{ $payment['amount'] }} on {{ $payment['date'] }}"
                                        title="Delete payment"
                                        class="flex h-7 w-7 items-center justify-center rounded-lg transition hover:bg-rose-500/10 hover:text-rose-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 dark:hover:text-rose-300"
                                    >
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v5M14 11v5" />
                                        </svg>
                                    </button>
                                @endif

                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="m9 18 6-6-6-6" />
                                </svg>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $columnCount }}" class="px-4 py-12 text-center">
                            <p class="font-display font-semibold text-slate-700 dark:text-slate-200">No payments recorded yet.</p>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Record the first payment to start the history.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
            @if (isset($footer) && trim((string) $footer) !== '')
                <tfoot>{{ $footer }}</tfoot>
            @endif
        </table>
    </div>
</section>

@if ($canManage)
    <form id="payment-edit-form" data-payment-edit method="POST" enctype="multipart/form-data" class="hidden">
        @csrf
        @method('PATCH')
        <input type="hidden" name="payment_id" value="">
        <input type="hidden" name="remove_slip" value="0" data-payment-remove-slip>
    </form>

    <form id="payment-delete-form" method="POST" class="hidden">
        @csrf
        @method('DELETE')
    </form>

    @if ($documentStoreRouteTemplate)
        <form id="payment-document-upload-form" data-payment-document-upload method="POST" enctype="multipart/form-data" class="hidden">
            @csrf
            <input type="hidden" name="expense_id" value="">
        </form>

        <form id="payment-document-delete-form" data-payment-document-delete-form method="POST" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endif
@endif

<dialog
    id="payment-detail"
    aria-labelledby="payment-detail-title"
    data-update-route-template="{{ $updateRouteTemplate }}"
    data-document-upload-route-template="{{ $documentStoreRouteTemplate ?? '' }}"
    class="m-auto w-[min(40rem,calc(100vw-2rem))] max-h-[88vh] rounded-2xl border border-slate-300/60 bg-white/95 p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/50 backdrop:backdrop-blur-sm dark:border-white/10 dark:bg-slate-900/95 dark:text-white"
>
    <div class="flex max-h-[88vh] flex-col">
        <div class="flex items-start justify-between gap-4 border-b border-slate-300/40 px-5 py-4 dark:border-white/10">
            <div>
                <h2 id="payment-detail-title" class="font-display text-lg font-semibold tracking-tight">{{ $canManage ? 'Edit payment' : 'Payment details' }}</h2>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400" data-payment-summary>—</p>
            </div>

            <button
                type="button"
                data-payment-close
                aria-label="Close payment details"
                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-500/10 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:hover:text-slate-200"
            >
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto px-5 py-4">
            @if ($hasOldPayment && $errors->any())
                <div class="mb-4 rounded-xl border border-rose-400/30 bg-rose-500/10 px-3.5 py-3 text-sm text-rose-800 dark:text-rose-200" role="alert">
                    <p class="font-semibold">Could not save payment</p>
                    <ul class="mt-1 list-inside list-disc space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div role="tablist" aria-label="Payment sections" class="flex gap-1 rounded-xl bg-slate-100/70 p-1 dark:bg-white/5">
                <button
                    type="button"
                    role="tab"
                    id="payment-form-tab-details"
                    data-payment-form-tab="details"
                    aria-controls="payment-form-panel-details"
                    aria-selected="true"
                    class="tab-button flex-1"
                >
                    Payment details
                </button>
                <button
                    type="button"
                    role="tab"
                    id="payment-form-tab-slip"
                    data-payment-form-tab="slip"
                    aria-controls="payment-form-panel-slip"
                    aria-selected="false"
                    class="tab-button flex-1"
                >
                    Payment slip
                </button>
            </div>

            <div
                id="payment-form-panel-details"
                data-payment-form-panel="details"
                role="tabpanel"
                aria-labelledby="payment-form-tab-details"
                class="mt-4 space-y-3.5"
            >
                @if ($canManage)
                    <div class="grid gap-3.5 sm:grid-cols-2">
                        <div>
                            <label for="edit-payment-amount" class="label">Amount</label>
                            <input id="edit-payment-amount" name="amount" form="payment-edit-form" type="number" step="0.01" min="0.01" required placeholder="0.00" class="field mt-1.5">
                        </div>

                        <div>
                            <label for="edit-payment-method" class="label">Method</label>
                            <select id="edit-payment-method" name="method" form="payment-edit-form" required class="field mt-1.5">
                                @foreach (\App\Participation\Entities\PaymentMethod::cases() as $method)
                                    <option value="{{ $method->value }}">{{ $method->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        @if ($showType)
                            <div>
                                <label for="edit-payment-type" class="label">Type</label>
                                <select id="edit-payment-type" name="kind" form="payment-edit-form" required class="field mt-1.5">
                                    @foreach (\App\Operations\Entities\ExpenseKind::cases() as $kind)
                                        <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <div>
                            <label for="edit-payment-date" class="label">Paid on</label>
                            <input id="edit-payment-date" name="paid_at" form="payment-edit-form" type="date" required class="field mt-1.5">
                        </div>
                    </div>

                    @if ($showNote)
                        <div>
                            <label for="edit-payment-note" class="label">Note <span class="font-normal text-slate-500">(optional)</span></label>
                            <input id="edit-payment-note" name="note" form="payment-edit-form" type="text" maxlength="2000" class="field mt-1.5">
                        </div>
                    @endif
                @else
                    <dl class="grid gap-3 sm:grid-cols-3">
                        <div class="glass-soft p-3">
                            <dt class="label">Paid on</dt>
                            <dd class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-100" data-payment-read-date>—</dd>
                        </div>
                        <div class="glass-soft p-3">
                            <dt class="label">Amount</dt>
                            <dd class="mt-1 font-display text-sm font-semibold tabular-nums text-slate-900 dark:text-white" data-payment-read-amount>—</dd>
                        </div>
                        <div class="glass-soft p-3">
                            <dt class="label">Method</dt>
                            <dd class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-100" data-payment-read-method>—</dd>
                        </div>
                        @if ($showType)
                            <div class="glass-soft p-3">
                                <dt class="label">Type</dt>
                                <dd class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-100" data-payment-read-type>—</dd>
                            </div>
                        @endif
                        @if ($showNote)
                            <div class="glass-soft p-3 sm:col-span-3">
                                <dt class="label">Note</dt>
                                <dd class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-100" data-payment-read-note>—</dd>
                            </div>
                        @endif
                    </dl>
                @endif

                <dl class="grid gap-3 sm:grid-cols-2">
                    <div class="glass-soft p-3">
                        <dt class="label">Added by</dt>
                        <dd class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-100" data-payment-field-added-by>—</dd>
                    </div>
                    <div class="glass-soft p-3">
                        <dt class="label">Last updated by</dt>
                        <dd class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-100" data-payment-field-updated-by>—</dd>
                    </div>
                </dl>
            </div>

            <div
                id="payment-form-panel-slip"
                data-payment-form-panel="slip"
                role="tabpanel"
                aria-labelledby="payment-form-tab-slip"
                hidden
                class="mt-4 space-y-3"
            >
                <div data-payment-slip-preview hidden class="overflow-hidden rounded-xl border border-slate-300/50 bg-slate-100/60 dark:border-white/10 dark:bg-black/20">
                    <img data-payment-slip-image hidden alt="Payment slip" class="mx-auto max-h-[24rem] w-auto object-contain">
                    <div data-payment-slip-pdf hidden class="h-[24rem] w-full overflow-y-auto bg-slate-200/50 p-3 dark:bg-black/30">
                        <p data-payment-slip-pdf-status class="px-2 py-6 text-center text-sm text-slate-500 dark:text-slate-400">Loading PDF…</p>
                        <div data-payment-slip-pdf-pages class="mx-auto space-y-3"></div>
                    </div>
                </div>

                <div data-payment-slip-empty class="rounded-xl border border-dashed border-slate-300/60 px-4 py-6 text-center dark:border-white/10">
                    <p class="font-display font-semibold text-slate-700 dark:text-slate-200" data-payment-slip-empty-title>No slip uploaded for this payment.</p>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" data-payment-slip-empty-hint>{{ $canManage ? 'Choose a file below.' : 'No slip was attached to this payment.' }}</p>
                </div>

                <div data-payment-slip-meta hidden class="flex flex-wrap items-center justify-between gap-2">
                    <p class="truncate text-sm font-medium text-slate-700 dark:text-slate-200" data-payment-slip-name>Payment slip</p>
                    <div class="flex flex-wrap items-center gap-3">
                        <a href="#" target="_blank" rel="noopener" data-payment-open-original class="link text-xs">Open original</a>
                        <a href="#" data-payment-download class="link text-xs">Download</a>
                    </div>
                </div>

                @if ($documentStoreRouteTemplate)
                    <div data-payment-document-list class="space-y-2"></div>
                    <p data-payment-document-empty class="text-sm text-slate-500 dark:text-slate-400">No documents attached to this payment.</p>
                @endif

                @if ($canManage)
                    @if ($slipAccept)
                        <div data-payment-slip-actions class="flex flex-wrap gap-2">
                            <x-ui.button type="button" variant="secondary" size="sm" data-payment-slip-change>{{ $slipChangeLabel }}</x-ui.button>
                            @if ($slipRemoveLabel)
                                <x-ui.button type="button" variant="secondary" size="sm" data-payment-slip-remove>{{ $slipRemoveLabel }}</x-ui.button>
                            @endif
                        </div>

                        @if ($documentStoreRouteTemplate === null)
                            <div data-payment-slip-upload hidden class="space-y-3 rounded-xl border border-slate-300/50 bg-white/45 p-3.5 dark:border-white/10 dark:bg-white/5">
                                <div>
                                    <label for="edit-payment-slip" class="label">Choose payment slip</label>
                                    <input id="edit-payment-slip" name="slip" form="payment-edit-form" type="file" accept="{{ $slipAccept }}" class="field mt-1.5">
                                </div>

                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $slipHelp }}</p>
                                <p class="text-xs font-medium text-amber-700 dark:text-amber-300" data-payment-slip-pending-removal hidden>The current slip will be removed when you save.</p>
                                <p class="text-xs font-medium text-violet-700 dark:text-violet-300" data-payment-slip-selected hidden></p>
                                <button type="button" data-payment-slip-keep hidden class="link text-xs">Keep current slip</button>
                            </div>
                        @endif
                    @endif

                    @if ($documentStoreRouteTemplate)
                        <div data-payment-document-upload hidden class="space-y-3 rounded-xl border border-slate-300/50 bg-white/45 p-3.5 dark:border-white/10 dark:bg-white/5">
                            <div>
                                <label for="edit-payment-documents" class="label">Add a document</label>
                                <input
                                    id="edit-payment-documents"
                                    name="file"
                                    form="payment-document-upload-form"
                                    type="file"
                                    accept="{{ $slipAccept }}"
                                    class="field mt-1.5"
                                >
                            </div>

                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $slipHelp }}</p>
                            <p class="text-xs font-medium text-violet-700 dark:text-violet-300" data-payment-document-selected hidden></p>
                            <x-ui.button type="submit" form="payment-document-upload-form" variant="secondary" size="sm">Upload document</x-ui.button>
                        </div>
                    @endif
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-300/40 px-5 py-3 dark:border-white/10">
            @if ($canManage)
                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit" form="payment-edit-form">Save changes</x-ui.button>
                    <x-ui.button type="button" variant="secondary" size="sm" data-payment-delete-open>Delete</x-ui.button>
                </div>
            @endif
            <x-ui.button type="button" variant="secondary" size="sm" data-payment-close class="{{ $canManage ? '' : 'ml-auto' }}">Close</x-ui.button>
        </div>
    </div>
</dialog>

@if ($canManage)
    <dialog
        id="payment-delete-confirm"
        aria-labelledby="payment-delete-title"
        aria-describedby="payment-delete-description"
        data-payment-delete-confirm
        data-delete-route-template="{{ $deleteRouteTemplate }}"
        class="m-auto w-[min(28rem,calc(100vw-2rem))] max-h-[85vh] rounded-2xl border border-rose-300/60 bg-white/95 p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/50 backdrop:backdrop-blur-sm dark:border-rose-400/20 dark:bg-slate-900/95 dark:text-white"
    >
        <div class="flex gap-4 p-5">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-500/10 text-rose-600 dark:text-rose-300">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v5M14 11v5" />
                </svg>
            </span>

            <div>
                <h2 id="payment-delete-title" class="font-display text-lg font-semibold tracking-tight">Delete payment?</h2>
                <p id="payment-delete-description" class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $deleteDescription }}</p>
                <p data-payment-delete-summary class="mt-3 rounded-lg bg-rose-500/10 px-3 py-2 text-sm font-semibold text-rose-800 dark:text-rose-200">—</p>
            </div>
        </div>

        <div class="flex flex-wrap justify-end gap-2 border-t border-slate-300/40 px-5 py-3 dark:border-white/10">
            <x-ui.button type="button" variant="secondary" size="sm" data-payment-delete-cancel>Cancel</x-ui.button>
            <x-ui.button type="submit" form="payment-delete-form" variant="danger" size="sm">Delete payment</x-ui.button>
        </div>
    </dialog>
@endif
