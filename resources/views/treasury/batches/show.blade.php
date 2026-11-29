<x-layouts.app title="Treasury — {{ $batch->name }}">
    <x-ui.page-header
        eyebrow="Batch treasury"
        :title="$batch->name"
        description="Participant-level balances calculated from the active ticket price or the current ticket pricing rules."
    >
        <x-slot:actions>
            <a href="{{ route('home') }}" class="link text-sm">Back to home</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card
            label="Expected"
            :value="number_format($totals['expected'], 2)"
            tone="violet"
            hint="Across {{ $totals['participants'] }} active participants"
        />
        <x-ui.stat-card
            label="Collected"
            :value="number_format($totals['collected'], 2)"
            tone="emerald"
            hint="All recorded payments"
        />
        <x-ui.stat-card
            label="Remaining"
            :value="number_format($totals['remaining'], 2)"
            tone="amber"
            hint="Still to be collected"
        />
        <x-ui.stat-card
            label="Refundable"
            :value="number_format($totals['refundable'], 2)"
            tone="rose"
            hint="Collected above the expected amount"
        />
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-ui.stat-card
            label="Handed over"
            :value="number_format($handovers['handedOver'], 2)"
            tone="sky"
            hint="Confirmed handovers only"
        />
        <x-ui.stat-card
            label="Pending handover"
            :value="number_format($handovers['pending'], 2)"
            tone="amber"
            hint="Waiting for the recipient"
        />
        <x-ui.stat-card
            label="Balance in hand"
            :value="number_format($handovers['inHand'], 2)"
            :tone="$handovers['inHand'] < 0 ? 'rose' : 'emerald'"
            hint="Collected minus confirmed handovers"
        />
    </div>

    <x-ui.glass-card
        title="Record handover"
        subtitle="Send collected money to the Main Treasurer or an organiser. The recipient must confirm receipt."
        class="mb-6"
    >
        @if ($recipients->isEmpty())
            <p class="text-sm text-slate-600 dark:text-slate-400">
                There are no recipients available yet. Assign an organiser or add a Main Treasurer first.
            </p>
        @else
            <form
                method="POST"
                action="{{ route('fund-transfers.store', $batch) }}"
                class="grid gap-4 sm:grid-cols-2"
            >
                @csrf

                <div>
                    <label for="handover-to-user" class="label">Received by</label>
                    <select id="handover-to-user" name="to_user_id" class="field mt-1.5" required>
                        <option value="">Choose a recipient</option>
                        @foreach ($recipients as $recipient)
                            <option value="{{ $recipient->id }}" @selected((string) old('to_user_id') === (string) $recipient->id)>
                                {{ $recipient->name }} &mdash; {{ $recipient->role->label() }}
                            </option>
                        @endforeach
                    </select>
                    @error('to_user_id')
                        <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="handover-amount" class="label">Amount</label>
                    <input
                        id="handover-amount"
                        name="amount"
                        type="number"
                        min="0.01"
                        step="0.01"
                        value="{{ old('amount') }}"
                        class="field mt-1.5"
                        placeholder="0.00"
                        required
                    >
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                        Available to hand over: {{ number_format($handovers['inHand'], 2) }}
                    </p>
                    @error('amount')
                        <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="handover-method" class="label">Method</label>
                    <select id="handover-method" name="method" class="field mt-1.5" required>
                        @foreach (\App\Participation\Entities\FundTransferMethod::cases() as $method)
                            <option value="{{ $method->value }}" @selected(old('method', 'cash') === $method->value)>
                                {{ $method->label() }}
                            </option>
                        @endforeach
                    </select>
                    @error('method')
                        <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="handover-date" class="label">Handed over on</label>
                    <input
                        id="handover-date"
                        name="handed_over_at"
                        type="date"
                        value="{{ old('handed_over_at', now()->toDateString()) }}"
                        class="field mt-1.5"
                        required
                    >
                    @error('handed_over_at')
                        <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="handover-reference" class="label">Reference <span class="font-normal text-slate-400">(optional)</span></label>
                    <input
                        id="handover-reference"
                        name="reference"
                        type="text"
                        maxlength="255"
                        value="{{ old('reference') }}"
                        class="field mt-1.5"
                        placeholder="Bank reference or receipt number"
                    >
                    @error('reference')
                        <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="handover-note" class="label">Note <span class="font-normal text-slate-400">(optional)</span></label>
                    <input
                        id="handover-note"
                        name="note"
                        type="text"
                        maxlength="1000"
                        value="{{ old('note') }}"
                        class="field mt-1.5"
                        placeholder="Any detail the recipient should know"
                    >
                    @error('note')
                        <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">
                    <x-ui.button type="submit">Record handover</x-ui.button>
                </div>
            </form>
        @endif
    </x-ui.glass-card>

    <x-fund-transfers.list
        :transfers="$handovers['history']"
        :show-actions="true"
        class="mb-6"
    />

    <div class="glass overflow-hidden">
        <div role="tablist" aria-label="Batch treasury participant views" class="flex gap-1 overflow-x-auto p-2 sm:p-3">
            <a
                href="{{ route('treasury.batches.show', ['batch' => $batch, 'tab' => 'attention']) }}"
                role="tab"
                id="tab-attention"
                aria-controls="panel-attention"
                aria-selected="{{ $filters['activeTab'] === 'attention' ? 'true' : 'false' }}"
                class="tab-button {{ $filters['activeTab'] === 'attention' ? 'tab-button-active' : '' }}"
            >
                Needs attention ({{ $totals['needsAttention'] }})
            </a>
            <a
                href="{{ route('treasury.batches.show', ['batch' => $batch, 'tab' => 'settled']) }}"
                role="tab"
                id="tab-settled"
                aria-controls="panel-settled"
                aria-selected="{{ $filters['activeTab'] === 'settled' ? 'true' : 'false' }}"
                class="tab-button {{ $filters['activeTab'] === 'settled' ? 'tab-button-active' : '' }}"
            >
                Settled participants ({{ $totals['settled'] }})
            </a>
        </div>
    </div>

    @if ($filters['activeTab'] === 'attention')
        <section id="panel-attention" role="tabpanel" aria-labelledby="tab-attention" class="mt-6">
            <div class="glass overflow-hidden">
                <form
                    method="GET"
                    action="{{ route('treasury.batches.show', $batch) }}"
                    data-auto-filter
                    class="flex flex-wrap items-end gap-3 border-b border-slate-300/40 p-4 dark:border-white/10 sm:p-5"
                >
                    <input type="hidden" name="tab" value="attention">

                    <div class="min-w-48 flex-1">
                        <label for="attention-search" class="label">Search</label>
                        <input
                            id="attention-search"
                            name="attention_search"
                            type="search"
                            value="{{ $filters['attentionSearch'] }}"
                            placeholder="Name, phone, NIC or email"
                            class="field mt-1.5"
                        >
                    </div>

                    <a href="{{ route('treasury.batches.show', ['batch' => $batch, 'tab' => 'attention']) }}" class="link pb-2.5 text-sm">Reset</a>
                </form>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
                        <thead class="table-head">
                            <tr>
                                <th scope="col" class="px-4 py-3">Participant</th>
                                <th scope="col" class="px-4 py-3 text-right">Total ticket price</th>
                                <th scope="col" class="px-4 py-3 text-right">Remaining</th>
                                <th scope="col" class="px-4 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-300/30 dark:divide-white/5">
                            @forelse ($attention as $row)
                                <tr class="table-row">
                                    <td class="px-4 py-3">
                                        <p class="font-display font-semibold text-slate-900 dark:text-white">
                                            <a href="{{ route('participants.show', $row['participant']) }}" class="transition hover:text-violet-700 dark:hover:text-violet-300">{{ $row['name'] }}</a>
                                        </p>
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                            {{ $row['priceSource'] === 'issued_ticket' ? 'Active ticket price' : 'Current ticket pricing' }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($row['expected'], 2) }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums">
                                        @if ($row['remaining'] > 0)
                                            {{ number_format($row['remaining'], 2) }}
                                        @else
                                            &mdash;
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('participants.show', $row['participant']) }}" class="link whitespace-nowrap text-xs">
                                            View details &rarr;
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-14 text-center text-sm text-slate-500 dark:text-slate-400">
                                        No participants match the current search.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($attention->hasPages())
                    <div class="border-t border-slate-300/40 p-4 dark:border-white/10">
                        {{ $attention->links() }}
                    </div>
                @endif
            </div>
        </section>
    @else
        <section id="panel-settled" role="tabpanel" aria-labelledby="tab-settled" class="mt-6">
            <div class="glass overflow-hidden">
                <form
                    method="GET"
                    action="{{ route('treasury.batches.show', $batch) }}"
                    data-auto-filter
                    class="flex flex-wrap items-end gap-3 border-b border-slate-300/40 p-4 dark:border-white/10 sm:p-5"
                >
                    <input type="hidden" name="tab" value="settled">

                    <div class="min-w-48 flex-1">
                        <label for="settled-search" class="label">Search</label>
                        <input
                            id="settled-search"
                            name="settled_search"
                            type="search"
                            value="{{ $filters['settledSearch'] }}"
                            placeholder="Name, phone, NIC or email"
                            class="field mt-1.5"
                        >
                    </div>

                    <a href="{{ route('treasury.batches.show', ['batch' => $batch, 'tab' => 'settled']) }}" class="link pb-2.5 text-sm">Reset</a>
                </form>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
                        <thead class="table-head">
                            <tr>
                                <th scope="col" class="px-4 py-3">Participant</th>
                                <th scope="col" class="px-4 py-3 text-right">Expected</th>
                                <th scope="col" class="px-4 py-3 text-right">Collected</th>
                                <th scope="col" class="px-4 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-300/30 dark:divide-white/5">
                            @forelse ($settled as $row)
                                <tr class="table-row">
                                    <td class="px-4 py-3">
                                        <p class="font-display font-semibold text-slate-900 dark:text-white">
                                            <a href="{{ route('participants.show', $row['participant']) }}" class="transition hover:text-violet-700 dark:hover:text-violet-300">{{ $row['name'] }}</a>
                                        </p>
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                            {{ $row['priceSource'] === 'issued_ticket' ? 'Active ticket price' : 'Current ticket pricing' }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($row['expected'], 2) }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($row['collected'], 2) }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('participants.show', $row['participant']) }}" class="link whitespace-nowrap text-xs">
                                            View details &rarr;
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-14 text-center text-sm text-slate-500 dark:text-slate-400">
                                        No settled participants match the current search.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($settled->hasPages())
                    <div class="border-t border-slate-300/40 p-4 dark:border-white/10">
                        {{ $settled->links() }}
                    </div>
                @endif
            </div>
        </section>
    @endif
</x-layouts.app>
