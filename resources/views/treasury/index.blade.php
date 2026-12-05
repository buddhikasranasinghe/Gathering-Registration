<x-layouts.app title="Treasury">
    <x-ui.page-header
        eyebrow="Collections"
        title="Treasury"
        description="A clear view of collections, handovers, participants, and activity spending."
    />

    @php
        $participantCount = $totals['needsAttention'] + $totals['settled'];
        $pendingCount = $handovers['pending']->count();
        $overBudgetCount = $funds['activities']->filter(fn ($activity): bool => $activity->isOverBudget())->count();
        $cashWithBatches = $batches->filter(fn (array $group): bool => $group['inHand'] < 0)->count();

        $mainSections = [
            ['key' => 'overview', 'label' => 'Overview', 'url' => route('treasury.index', ['section' => 'overview'])],
            ['key' => 'batches', 'label' => 'Batches', 'url' => route('treasury.index', ['section' => 'batches'])],
            [
                'key' => 'participants',
                'label' => 'Participants ('.$participantCount.')',
                'url' => route('treasury.index', ['section' => 'participants', 'tab' => $filters['activeTab']]),
            ],
            [
                'key' => 'handovers',
                'label' => 'Handovers ('.$pendingCount.')',
                'url' => route('treasury.index', ['section' => 'handovers']),
            ],
            ['key' => 'activity', 'label' => 'Activity funds', 'url' => route('treasury.index', ['section' => 'activity'])],
        ];
    @endphp

    <x-ui.section-tabs
        :tabs="$mainSections"
        :active="$section"
        label="Treasury sections"
        class="mb-6"
    />

    @if ($section === 'overview')
        <section id="section-panel-overview" role="tabpanel" aria-labelledby="section-tab-overview" class="space-y-6">
            <div class="glass relative overflow-hidden p-5">
                <p class="text-[0.65rem] font-semibold uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">
                    Cash held by you
                </p>

                <p class="mt-2 font-display text-3xl font-semibold tabular-nums text-slate-900 dark:text-white">
                    {{ number_format($yourCash['gross'] ?? $yourCash['total'], 2) }}
                </p>

                @if (array_key_exists('gross', $yourCash))
                    <dl class="mt-3 space-y-1 text-xs text-slate-500 dark:text-slate-400">
                        <div class="flex items-center justify-between gap-3">
                            <dt>Main Treasury</dt>
                            <dd class="tabular-nums">{{ number_format($yourCash['gross'], 2) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt>Reserved for refunds</dt>
                            <dd class="tabular-nums">&minus;{{ number_format($yourCash['reserve'], 2) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 font-semibold text-slate-700 dark:text-slate-200">
                            <dt>Available to allocate</dt>
                            <dd class="tabular-nums">{{ number_format($yourCash['available'], 2) }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        @if (count($yourCash['parts']) === 0)
                            No treasury or organiser role
                        @else
                            {{ collect($yourCash['parts'])->map(fn (array $part): string => $part['label'].' '.number_format($part['amount'], 2))->implode(' + ') }}
                            = {{ number_format($yourCash['total'], 2) }}
                        @endif
                    </p>
                @endif
            </div>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-ui.stat-card
                    label="Expected"
                    :value="number_format($totals['expected'], 2)"
                    tone="violet"
                    hint="Across {{ $totals['participants'] }} households"
                />
                <x-ui.stat-card
                    label="Collected"
                    :value="number_format($totals['collected'], 2)"
                    tone="emerald"
                    hint="All recorded payments"
                />
                <x-ui.stat-card
                    label="Outstanding"
                    :value="number_format($totals['remaining'], 2)"
                    tone="amber"
                    hint="Still to be collected from confirmed attendees"
                />
                <x-ui.stat-card
                    label="Refundable"
                    :value="number_format($totals['refundable'], 2)"
                    tone="rose"
                    hint="Kept aside, not usable"
                />
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                <x-ui.glass-card
                    title="Action required"
                    subtitle="Start here to clear today's follow-ups."
                >
                    <ul class="space-y-3 text-sm">
                        <li class="flex items-start justify-between gap-3">
                            <span class="text-slate-600 dark:text-slate-300">Pending handovers to review</span>
                            <a href="{{ route('treasury.index', ['section' => 'handovers']) }}" class="link whitespace-nowrap text-xs">
                                {{ $pendingCount }} to review &rarr;
                            </a>
                        </li>
                        <li class="flex items-start justify-between gap-3">
                            <span class="text-slate-600 dark:text-slate-300">Participants still owing money</span>
                            <a href="{{ route('treasury.index', ['section' => 'participants', 'tab' => 'attention']) }}" class="link whitespace-nowrap text-xs">
                                {{ $totals['needsAttention'] }} to follow up &rarr;
                            </a>
                        </li>
                        @if ($totals['refundDue'] > 0)
                            <li class="flex items-start justify-between gap-3">
                                <span class="text-slate-600 dark:text-slate-300">Refunds to review</span>
                                <a href="{{ route('treasury.index', ['section' => 'participants', 'tab' => 'settled']) }}" class="link whitespace-nowrap text-xs">
                                    {{ $totals['refundDue'] }} to review &rarr;
                                </a>
                            </li>
                        @endif
                        <li class="flex items-start justify-between gap-3">
                            <span class="text-slate-600 dark:text-slate-300">Activity budgets over budget</span>
                            <a href="{{ route('treasury.index', ['section' => 'activity']) }}" class="link whitespace-nowrap text-xs">
                                {{ $overBudgetCount }} to review &rarr;
                            </a>
                        </li>
                        @if ($cashWithBatches > 0)
                            <li class="flex items-start justify-between gap-3">
                                <span class="text-slate-600 dark:text-slate-300">Batches with a negative balance in hand</span>
                                <a href="{{ route('treasury.index', ['section' => 'batches']) }}" class="link whitespace-nowrap text-xs">
                                    {{ $cashWithBatches }} to check &rarr;
                                </a>
                            </li>
                        @endif
                    </ul>
                </x-ui.glass-card>

                <x-ui.glass-card
                    title="Cash position"
                    subtitle="Where the collected money is right now."
                    class="lg:col-span-2"
                >
                    <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
                        <div class="glass-soft p-4">
                            <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Collected</dt>
                            <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($totals['collected'], 2) }}</dd>
                        </div>
                        <div class="glass-soft p-4">
                            <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Reserved for refund</dt>
                            <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-rose-700 dark:text-rose-300">{{ number_format($totals['refundable'], 2) }}</dd>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Do not spend</p>
                        </div>
                        <div class="glass-soft p-4">
                            <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Handed over</dt>
                            <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($handovers['totals']['handedOver'], 2) }}</dd>
                        </div>
                        <div class="glass-soft p-4">
                            <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">In hand</dt>
                            <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($handovers['totals']['inHand'], 2) }}</dd>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ number_format($handovers['totals']['usableInHand'], 2) }} usable by batches</p>
                        </div>
                        <div class="glass-soft p-4">
                            <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Paid to activities</dt>
                            <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($funds['totals']['paidToActivities'], 2) }}</dd>
                        </div>
                        <div class="glass-soft p-4">
                            <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">After activity payments</dt>
                            <dd class="mt-1 font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($funds['totals']['cashBalance'], 2) }}</dd>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Usable collections minus spending</p>
                        </div>
                    </dl>
                </x-ui.glass-card>
            </div>
        </section>
    @elseif ($section === 'batches')
        <section id="section-panel-batches" role="tabpanel" aria-labelledby="section-tab-batches">
            <x-ui.glass-card
                title="Batch breakdown"
                subtitle="Compare collection and handover position across batches."
            >
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
                        <thead class="table-head">
                            <tr>
                                <th scope="col" class="px-4 py-3">Batch</th>
                                <th scope="col" class="px-4 py-3 text-right">Expected</th>
                                <th scope="col" class="px-4 py-3 text-right">Collected</th>
                                <th scope="col" class="px-4 py-3 text-right">Outstanding</th>
                                <th scope="col" class="px-4 py-3 text-right">In hand</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-300/30 dark:divide-white/5">
                            @forelse ($batches->sortByDesc('remaining') as $group)
                                <tr class="table-row">
                                    <td class="px-4 py-3">
                                        <p class="font-display font-semibold text-slate-900 dark:text-white">{{ $group['name'] }}</p>
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $group['participants'] }} participants</p>
                                    </td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($group['expected'], 2) }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($group['collected'], 2) }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums">
                                        {{ number_format($group['remaining'], 2) }}
                                        @if ($group['refundable'] > 0)
                                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ number_format($group['refundable'], 2) }} refundable</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right tabular-nums">
                                        {{ number_format($group['inHand'], 2) }}
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ number_format($group['usableInHand'], 2) }} usable</p>
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ number_format($group['handedOver'], 2) }} handed over</p>
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($group['pendingHandover'] > 0)
                                            <x-ui.badge tone="amber">Handover pending</x-ui.badge>
                                        @elseif ($group['needsAttention'] > 0)
                                            <x-ui.badge tone="amber">{{ $group['needsAttention'] }} owed</x-ui.badge>
                                        @elseif ($group['refundDue'] > 0)
                                            <x-ui.badge tone="rose">{{ $group['refundDue'] }} refund due</x-ui.badge>
                                        @else
                                            <x-ui.badge tone="emerald">Up to date</x-ui.badge>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($group['batch'])
                                            <a href="{{ route('treasury.batches.show', $group['batch']) }}" class="link whitespace-nowrap text-xs">
                                                View batch &rarr;
                                            </a>
                                        @else
                                            <span class="text-slate-400 dark:text-slate-500">&mdash;</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-14 text-center text-sm text-slate-500 dark:text-slate-400">
                                        No batches have been created yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-ui.glass-card>
        </section>
    @elseif ($section === 'participants')
        <section id="section-panel-participants" role="tabpanel" aria-labelledby="section-tab-participants">
            <div role="tablist" aria-label="Treasury participant views" class="tab-list">
                <a
                    href="{{ route('treasury.index', ['section' => 'participants', 'tab' => 'attention']) }}"
                    role="tab"
                    id="tab-attention"
                    aria-controls="panel-attention"
                    aria-selected="{{ $filters['activeTab'] === 'attention' ? 'true' : 'false' }}"
                    class="tab-button {{ $filters['activeTab'] === 'attention' ? 'tab-button-active' : '' }}"
                >
                    Needs attention ({{ $totals['needsAttention'] }})
                </a>
                <a
                    href="{{ route('treasury.index', ['section' => 'participants', 'tab' => 'settled']) }}"
                    role="tab"
                    id="tab-settled"
                    aria-controls="panel-settled"
                    aria-selected="{{ $filters['activeTab'] === 'settled' ? 'true' : 'false' }}"
                    class="tab-button {{ $filters['activeTab'] === 'settled' ? 'tab-button-active' : '' }}"
                >
                    Settled participants ({{ $totals['settled'] }})
                </a>
            </div>

            @if ($filters['activeTab'] === 'attention')
                <section id="panel-attention" role="tabpanel" aria-labelledby="tab-attention" class="mt-6">
                    <div class="glass overflow-hidden">
                        <form
                            method="GET"
                            action="{{ route('treasury.index') }}"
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

                            <div>
                                <label for="attention-batch" class="label">Batch</label>
                                <select id="attention-batch" name="attention_batch" class="field mt-1.5">
                                    <option value="">All batches</option>
                                    @foreach ($batches as $group)
                                        <option
                                            value="{{ $group['batchId'] ?? 'unassigned' }}"
                                            @selected($filters['attentionBatch'] === (string) ($group['batchId'] ?? 'unassigned'))
                                        >
                                            {{ $group['name'] }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <a href="{{ route('treasury.index', ['section' => 'participants', 'tab' => 'attention']) }}" class="link pb-2.5 text-sm">Reset</a>
                        </form>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
                                <thead class="table-head">
                                    <tr>
                                        <th scope="col" class="px-4 py-3">Participant</th>
                                        <th scope="col" class="px-4 py-3">Batch</th>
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
                                            <td class="px-4 py-3">{{ $row['batchName'] }}</td>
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
                                            <td colspan="5" class="px-4 py-14 text-center text-sm text-slate-500 dark:text-slate-400">
                                                No participants match the current filters.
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
                            action="{{ route('treasury.index') }}"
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

                            <a href="{{ route('treasury.index', ['section' => 'participants', 'tab' => 'settled']) }}" class="link pb-2.5 text-sm">Reset</a>
                        </form>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
                                <thead class="table-head">
                                    <tr>
                                        <th scope="col" class="px-4 py-3">Participant</th>
                                        <th scope="col" class="px-4 py-3">Batch</th>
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
                                            <td class="px-4 py-3">{{ $row['batchName'] }}</td>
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
                                            <td colspan="5" class="px-4 py-14 text-center text-sm text-slate-500 dark:text-slate-400">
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
    @elseif ($section === 'handovers')
        <section id="section-panel-handovers" role="tabpanel" aria-labelledby="section-tab-handovers" class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <x-ui.stat-card
                    label="Received by Main Treasurer"
                    :value="number_format($handovers['totals']['receivedByMain'], 2)"
                    tone="emerald"
                    hint="Confirmed money received by the Main Treasury"
                />
                <x-ui.stat-card
                    label="Sent from Main Treasurer"
                    :value="number_format($handovers['totals']['sentFromMain'], 2)"
                    tone="sky"
                    hint="Confirmed money sent from the Main Treasury"
                />
                <x-ui.stat-card
                    label="Sent by batches"
                    :value="number_format($handovers['totals']['handedOver'], 2)"
                    tone="sky"
                    hint="Pending and confirmed handovers to treasurers and organisers"
                />
                <x-ui.stat-card
                    label="Returned by organisers"
                    :value="number_format($handovers['totals']['returned'], 2)"
                    tone="violet"
                    hint="Confirmed leftover money returned"
                />
                <x-ui.stat-card
                    label="Pending confirmation"
                    :value="number_format($handovers['totals']['pending'], 2)"
                    tone="amber"
                    hint="Waiting for the recipient"
                />
            </div>

            @php
                $handoverTabs = [
                    ['key' => 'send', 'label' => 'Send', 'url' => route('treasury.index', ['section' => 'handovers', 'direction' => 'send'])],
                    ['key' => 'receive', 'label' => 'Receive', 'url' => route('treasury.index', ['section' => 'handovers', 'direction' => 'receive'])],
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
                    title="Send money"
                    subtitle="Pay a batch treasurer or an organiser. The recipient must confirm receipt."
                >
                    <x-fund-transfers.send-form
                        :action="route('fund-transfers.main.store')"
                        :recipients="$mainRecipients"
                        :activities="$activities"
                        :available="$handovers['totals']['usableWithMain']"
                        :upload-url="route('treasury.receipts.upload-url')"
                        id-prefix="main-send"
                        submit-label="Send money"
                        :activity-first="true"
                        empty-message="Add a batch treasurer or assign an organiser before sending money."
                    />
                </x-ui.glass-card>

                <x-fund-transfers.list
                    title="Money sent"
                    :transfers="$handovers['outgoing']"
                    :show-batch="true"
                    :show-activity="true"
                    :show-direction="true"
                    :show-actions="true"
                    empty-message="No money has been sent from the Main Treasury yet."
                />
            @else
                <x-fund-transfers.list
                    title="Pending handovers"
                    :transfers="$handovers['incoming']->filter(fn ($transfer): bool => $transfer->isPending())"
                    :show-batch="true"
                    :show-activity="true"
                    :show-direction="true"
                    :show-actions="true"
                    empty-message="No handovers are waiting for your confirmation."
                />

                <x-fund-transfers.list
                    title="Money received"
                    :transfers="$handovers['incoming']"
                    :show-batch="true"
                    :show-activity="true"
                    :show-direction="true"
                    empty-message="No money has been received by the Main Treasury yet."
                />
            @endif

            <x-fund-transfers.list
                title="Handover history"
                :transfers="$handovers['history']"
                :show-batch="true"
                :show-activity="true"
                :show-direction="true"
            />
        </section>
    @else
        <section id="section-panel-activity" role="tabpanel" aria-labelledby="section-tab-activity" class="space-y-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-[0.65rem] font-semibold uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">Activity funds</p>
                    <h2 class="mt-1 font-display text-xl font-semibold tracking-tight text-slate-900 dark:text-white">Budgets and spending</h2>
                </div>
                <a href="{{ route('operations.activities.index') }}" class="link text-sm">Open operations &rarr;</a>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-ui.stat-card
                    label="Allocated"
                    :value="number_format($funds['totals']['allocated'], 2)"
                    tone="violet"
                    :hint="$funds['totals']['activities'] === 1 ? 'Across 1 activity' : 'Across '.$funds['totals']['activities'].' activities'"
                />
                <x-ui.stat-card
                    label="Paid to activities"
                    :value="number_format($funds['totals']['paidToActivities'], 2)"
                    tone="sky"
                    hint="From recorded activity payments"
                />
                <x-ui.stat-card
                    label="Unspent budget"
                    :value="number_format($funds['totals']['unspentBudget'], 2)"
                    :tone="$funds['totals']['unspentBudget'] < 0 ? 'rose' : 'amber'"
                    :hint="$funds['totals']['unspentBudget'] < 0 ? 'Spending above allocated budgets' : 'Budget still available'"
                />
                <x-ui.stat-card
                    label="Current balance"
                    :value="number_format($funds['totals']['cashBalance'], 2)"
                    :tone="$funds['totals']['cashBalance'] < 0 ? 'rose' : 'emerald'"
                    hint="Collections minus activity payments"
                />
            </div>

            <x-ui.glass-card
                title="Activity budgets"
                subtitle="Each activity shows its allocated budget, payments made so far, and the balance left."
            >
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
                        <thead class="table-head">
                            <tr>
                                <th scope="col" class="px-4 py-3">Activity</th>
                                <th scope="col" class="px-4 py-3 text-right">Allocated</th>
                                <th scope="col" class="px-4 py-3 text-right">Paid</th>
                                <th scope="col" class="px-4 py-3 text-right">Balance</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-300/30 dark:divide-white/5">
                            @forelse ($funds['activities'] as $activity)
                                <tr class="table-row">
                                    <td class="px-4 py-3">
                                        <a href="{{ route('operations.activities.show', $activity) }}" class="font-medium text-slate-900 hover:text-violet-700 dark:text-white dark:hover:text-violet-300">
                                            {{ $activity->name }}
                                        </a>
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                            {{ $activity->scheduled_at?->format('d M Y') ?? 'Schedule not set' }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format((float) $activity->budget_amount, 2) }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($activity->paidAmount(), 2) }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums">
                                        @if ($activity->isOverBudget())
                                            <span class="font-medium text-rose-600 dark:text-rose-300">{{ number_format(abs($activity->budgetLeft()), 2) }} over</span>
                                        @else
                                            <span class="text-emerald-700 dark:text-emerald-300">{{ number_format($activity->budgetLeft(), 2) }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($activity->isOverBudget())
                                            <x-ui.badge tone="rose">Over budget</x-ui.badge>
                                        @elseif ($activity->agreed_amount !== null && $activity->stillToPay() === 0.0)
                                            <x-ui.badge tone="emerald">Fully paid</x-ui.badge>
                                        @else
                                            <x-ui.badge tone="sky">Within budget</x-ui.badge>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('operations.activities.show', $activity) }}" class="link whitespace-nowrap text-xs">
                                            View activity &rarr;
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-14 text-center text-sm text-slate-500 dark:text-slate-400">
                                        No activities have been created yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-ui.glass-card>
        </section>
    @endif
</x-layouts.app>
