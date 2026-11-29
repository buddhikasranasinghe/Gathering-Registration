<x-layouts.app title="Treasury — {{ $batch->name }}">
    <x-ui.page-header
        eyebrow="Batch treasury"
        :title="$batch->name"
        description="Follow up on participant balances and hand this batch's collections to the Main Treasurer or an organiser."
    >
        <x-slot:actions>
            <x-ui.button :href="route('treasury.batches.show', ['batch' => $batch, 'section' => 'handovers'])">
                Record handover
            </x-ui.button>
            <a href="{{ route('home') }}" class="link text-sm">Back to home</a>
        </x-slot:actions>
    </x-ui.page-header>

    @php
        $pendingCount = $handovers['history']->filter(fn ($transfer): bool => $transfer->isPending())->count();

        $batchSections = [
            ['key' => 'overview', 'label' => 'Overview', 'url' => route('treasury.batches.show', ['batch' => $batch, 'section' => 'overview'])],
            [
                'key' => 'participants',
                'label' => 'Participants ('.$totals['needsAttention'].')',
                'url' => route('treasury.batches.show', ['batch' => $batch, 'section' => 'participants', 'tab' => $filters['activeTab']]),
            ],
            [
                'key' => 'handovers',
                'label' => 'Handovers ('.$pendingCount.')',
                'url' => route('treasury.batches.show', ['batch' => $batch, 'section' => 'handovers']),
            ],
        ];
    @endphp

    <x-ui.section-tabs
        :tabs="$batchSections"
        :active="$section"
        label="Batch treasury sections"
        class="mb-6"
    />

    @if ($section === 'overview')
        <section id="section-panel-overview" role="tabpanel" aria-labelledby="section-tab-overview" class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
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

            <div class="grid gap-4 lg:grid-cols-3">
                <x-ui.glass-card
                    title="Action required"
                    subtitle="The two things that need attention in this batch."
                >
                    <ul class="space-y-3 text-sm">
                        <li class="flex items-start justify-between gap-3">
                            <span class="text-slate-600 dark:text-slate-300">Participants still owing money</span>
                            <a href="{{ route('treasury.batches.show', ['batch' => $batch, 'section' => 'participants', 'tab' => 'attention']) }}" class="link whitespace-nowrap text-xs">
                                {{ $totals['needsAttention'] }} to follow up &rarr;
                            </a>
                        </li>
                        <li class="flex items-start justify-between gap-3">
                            <span class="text-slate-600 dark:text-slate-300">Money waiting for confirmation</span>
                            <a href="{{ route('treasury.batches.show', ['batch' => $batch, 'section' => 'handovers']) }}" class="link whitespace-nowrap text-xs">
                                {{ number_format($handovers['pending'], 2) }} &rarr;
                            </a>
                        </li>
                    </ul>
                </x-ui.glass-card>

                <x-ui.glass-card
                    title="Cash position"
                    subtitle="What has been collected and what is still in hand."
                    class="lg:col-span-2"
                >
                    <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <div class="glass-soft p-4">
                            <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Collected</dt>
                            <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($handovers['collected'], 2) }}</dd>
                        </div>
                        <div class="glass-soft p-4">
                            <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Handed over</dt>
                            <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($handovers['handedOver'], 2) }}</dd>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Confirmed only</p>
                        </div>
                        <div class="glass-soft p-4">
                            <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Pending handover</dt>
                            <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($handovers['pending'], 2) }}</dd>
                        </div>
                        <div class="glass-soft p-4">
                            <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">In hand</dt>
                            <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($handovers['usableInHand'], 2) }}</dd>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ number_format($handovers['inHand'], 2) }} held, {{ number_format($handovers['reserve'], 2) }} reserved</p>
                        </div>
                    </dl>
                </x-ui.glass-card>
            </div>
        </section>
    @elseif ($section === 'participants')
        <section id="section-panel-participants" role="tabpanel" aria-labelledby="section-tab-participants">
            <div class="glass overflow-hidden">
                <div role="tablist" aria-label="Batch treasury participant views" class="flex gap-1 overflow-x-auto p-2 sm:p-3">
                    <a
                        href="{{ route('treasury.batches.show', ['batch' => $batch, 'section' => 'participants', 'tab' => 'attention']) }}"
                        role="tab"
                        id="tab-attention"
                        aria-controls="panel-attention"
                        aria-selected="{{ $filters['activeTab'] === 'attention' ? 'true' : 'false' }}"
                        class="tab-button {{ $filters['activeTab'] === 'attention' ? 'tab-button-active' : '' }}"
                    >
                        Needs attention ({{ $totals['needsAttention'] }})
                    </a>
                    <a
                        href="{{ route('treasury.batches.show', ['batch' => $batch, 'section' => 'participants', 'tab' => 'settled']) }}"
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
                            <input type="hidden" name="section" value="participants">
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

                            <a href="{{ route('treasury.batches.show', ['batch' => $batch, 'section' => 'participants', 'tab' => 'attention']) }}" class="link pb-2.5 text-sm">Reset</a>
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
                            <input type="hidden" name="section" value="participants">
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

                            <a href="{{ route('treasury.batches.show', ['batch' => $batch, 'section' => 'participants', 'tab' => 'settled']) }}" class="link pb-2.5 text-sm">Reset</a>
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
                                                @if ($row['refundDue'])
                                                    <p class="mt-1"><x-ui.badge tone="rose">Refund due {{ number_format($row['refundable'], 2) }}</x-ui.badge></p>
                                                @endif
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
        </section>
    @else
        <section id="section-panel-handovers" role="tabpanel" aria-labelledby="section-tab-handovers" class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <x-ui.stat-card
                    label="Collected"
                    :value="number_format($handovers['collected'], 2)"
                    tone="emerald"
                    hint="Recorded batch payments"
                />
                <x-ui.stat-card
                    label="Sent"
                    :value="number_format($handovers['handedOver'], 2)"
                    tone="sky"
                    hint="Confirmed handovers only"
                />
                <x-ui.stat-card
                    label="Received"
                    :value="number_format($handovers['received'], 2)"
                    tone="violet"
                    hint="Confirmed money returned or advanced to this batch"
                />
                <x-ui.stat-card
                    label="Pending confirmation"
                    :value="number_format($handovers['pending'] + $handovers['incomingPending'], 2)"
                    tone="amber"
                    hint="Sent and incoming money waiting for confirmation"
                />
                <x-ui.stat-card
                    label="Balance in hand"
                    :value="number_format($handovers['usableInHand'], 2)"
                    :tone="$handovers['usableInHand'] < 0 ? 'rose' : 'emerald'"
                    :hint="number_format($handovers['inHand'], 2).' held, '.number_format($handovers['reserve'], 2).' reserved'"
                />
            </div>

            @php
                $handoverTabs = [
                    ['key' => 'send', 'label' => 'Send', 'url' => route('treasury.batches.show', ['batch' => $batch, 'section' => 'handovers', 'direction' => 'send'])],
                    ['key' => 'receive', 'label' => 'Receive', 'url' => route('treasury.batches.show', ['batch' => $batch, 'section' => 'handovers', 'direction' => 'receive'])],
                ];
            @endphp

            <x-ui.section-tabs
                :tabs="$handoverTabs"
                :active="$direction"
                id-prefix="handover-direction"
                label="Handover direction"
            />

            @if ($direction === 'send')
                <x-ui.glass-card
                    title="Record handover"
                    subtitle="Send collected money to the Main Treasurer or an organiser. The recipient must confirm receipt."
                >
                    <x-fund-transfers.send-form
                        :action="route('fund-transfers.store', $batch)"
                        :recipients="$recipients"
                        :activities="$activities"
                        :available="$handovers['usableInHand']"
                        id-prefix="batch-send"
                        empty-message="There are no recipients available yet. Assign an organiser or add a Main Treasurer first."
                    />
                </x-ui.glass-card>

                <x-fund-transfers.list
                    title="Money sent"
                    :transfers="$handovers['sent']"
                    :show-activity="true"
                    :show-direction="true"
                    :show-actions="true"
                    empty-message="No money has been sent from this batch yet."
                />
            @else
                <x-fund-transfers.list
                    title="Pending handovers"
                    :transfers="$handovers['incoming']->filter(fn ($transfer): bool => $transfer->isPending())"
                    :show-activity="true"
                    :show-direction="true"
                    :show-actions="true"
                    empty-message="No handovers are waiting for your confirmation."
                />

                <x-fund-transfers.list
                    title="Money received"
                    :transfers="$handovers['incoming']"
                    :show-activity="true"
                    :show-direction="true"
                    empty-message="No money has been received by this batch yet."
                />
            @endif

            <x-fund-transfers.list
                title="Handover history"
                :transfers="$handovers['history']"
                :show-activity="true"
                :show-direction="true"
            />
        </section>
    @endif
</x-layouts.app>
