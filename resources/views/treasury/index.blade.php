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

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6">
                <x-ui.stat-card
                    label="Expected"
                    :value="number_format($totals['expected'], 2)"
                    tone="violet"
                    hint="Across {{ $totals['confirmed'] }} confirmed households"
                />
                <x-ui.stat-card
                    label="Collected"
                    :value="number_format($handovers['totals']['receivedFromBatches'], 2)"
                    tone="emerald"
                    hint="Received from batch treasurers"
                />
                <x-ui.stat-card
                    label="To be collected"
                    :value="number_format($handovers['totals']['toBeCollected'], 2)"
                    tone="amber"
                    hint="With batches and completed activities"
                />
                <x-ui.stat-card
                    label="Outstanding"
                    :value="number_format($totals['remaining'], 2)"
                    tone="rose"
                    hint="Still to be collected from confirmed attendees"
                />
                <x-ui.stat-card
                    label="Total expenses"
                    :value="number_format($funds['totals']['paidToActivities'], 2)"
                    tone="sky"
                    hint="Paid by organisers for activities"
                />
                <x-ui.stat-card
                    label="Refundable"
                    :value="number_format($totals['refundable'], 2)"
                    tone="rose"
                    hint="Kept aside, not usable"
                />
            </div>

            @php
                $actionItems = collect([
                    [
                        'show' => $pendingCount > 0,
                        'label' => 'Pending handovers',
                        'detail' => 'Waiting for confirmation',
                        'count' => $pendingCount,
                        'countLabel' => $pendingCount === 1 ? 'to review' : 'to review',
                        'url' => route('treasury.index', ['section' => 'handovers']),
                        'icon' => 'treasury',
                        'tone' => 'amber',
                    ],
                    [
                        'show' => $totals['needsAttention'] > 0,
                        'label' => 'Participants owing',
                        'detail' => 'Still need to settle payment',
                        'count' => $totals['needsAttention'],
                        'countLabel' => $totals['needsAttention'] === 1 ? 'to follow up' : 'to follow up',
                        'url' => route('treasury.index', ['section' => 'participants', 'tab' => 'attention']),
                        'icon' => 'participants',
                        'tone' => 'rose',
                    ],
                    [
                        'show' => $overBudgetCount > 0,
                        'label' => 'Over-budget activities',
                        'detail' => 'Spending exceeded the budget',
                        'count' => $overBudgetCount,
                        'countLabel' => $overBudgetCount === 1 ? 'to review' : 'to review',
                        'url' => route('treasury.index', ['section' => 'activity']),
                        'icon' => 'operations',
                        'tone' => 'sky',
                    ],
                    [
                        'show' => $cashWithBatches > 0,
                        'label' => 'Negative batch balance',
                        'detail' => 'Batch cash in hand is negative',
                        'count' => $cashWithBatches,
                        'countLabel' => $cashWithBatches === 1 ? 'batch to check' : 'batches to check',
                        'url' => route('treasury.index', ['section' => 'batches']),
                        'icon' => 'batches',
                        'tone' => 'rose',
                    ],
                ])->where('show', true)->values();

                $actionTones = [
                    'amber' => [
                        'tile' => 'border-amber-500/20 bg-amber-500/[0.06] hover:border-amber-500/40 hover:bg-amber-500/[0.1] dark:border-amber-400/15 dark:bg-amber-400/[0.05] dark:hover:border-amber-400/30 dark:hover:bg-amber-400/[0.09]',
                        'icon' => 'bg-amber-500/15 text-amber-700 ring-amber-500/20 dark:bg-amber-400/15 dark:text-amber-300 dark:ring-amber-400/20',
                        'count' => 'text-amber-800 dark:text-amber-200',
                    ],
                    'rose' => [
                        'tile' => 'border-rose-500/20 bg-rose-500/[0.06] hover:border-rose-500/40 hover:bg-rose-500/[0.1] dark:border-rose-400/15 dark:bg-rose-400/[0.05] dark:hover:border-rose-400/30 dark:hover:bg-rose-400/[0.09]',
                        'icon' => 'bg-rose-500/15 text-rose-700 ring-rose-500/20 dark:bg-rose-400/15 dark:text-rose-300 dark:ring-rose-400/20',
                        'count' => 'text-rose-800 dark:text-rose-200',
                    ],
                    'sky' => [
                        'tile' => 'border-sky-500/20 bg-sky-500/[0.06] hover:border-sky-500/40 hover:bg-sky-500/[0.1] dark:border-sky-400/15 dark:bg-sky-400/[0.05] dark:hover:border-sky-400/30 dark:hover:bg-sky-400/[0.09]',
                        'icon' => 'bg-sky-500/15 text-sky-700 ring-sky-500/20 dark:bg-sky-400/15 dark:text-sky-300 dark:ring-sky-400/20',
                        'count' => 'text-sky-800 dark:text-sky-200',
                    ],
                ];
            @endphp

            <div class="grid gap-4">
                <x-ui.glass-card
                    title="Action required"
                    subtitle="Start here to clear today's follow-ups."
                >
                    @if ($actionItems->isEmpty())
                        <div class="flex items-center gap-3 rounded-2xl border border-emerald-500/20 bg-emerald-500/[0.06] px-4 py-4 dark:border-emerald-400/15 dark:bg-emerald-400/[0.05]">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-700 ring-1 ring-emerald-500/20 dark:bg-emerald-400/15 dark:text-emerald-300 dark:ring-emerald-400/20">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M20 6 9 17l-5-5" />
                                </svg>
                            </span>
                            <div>
                                <p class="text-sm font-semibold text-emerald-900 dark:text-emerald-100">All clear</p>
                                <p class="text-sm text-emerald-800/80 dark:text-emerald-200/70">Nothing needs attention right now.</p>
                            </div>
                        </div>
                    @else
                        <div class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-4">
                            @foreach ($actionItems as $item)
                                @php
                                    $tone = $actionTones[$item['tone']] ?? $actionTones['amber'];
                                @endphp

                                <a
                                    href="{{ $item['url'] }}"
                                    class="group flex items-center gap-4 rounded-2xl border p-4 transition duration-200 {{ $tone['tile'] }}"
                                >
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ring-1 {{ $tone['icon'] }}">
                                        <x-ui.icon :name="$item['icon']" class="h-5 w-5" />
                                    </span>

                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-semibold text-slate-900 dark:text-white">
                                            {{ $item['label'] }}
                                        </p>
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                            {{ $item['detail'] }}
                                        </p>
                                        <p class="mt-2 text-xs font-semibold {{ $tone['count'] }}">
                                            <span class="tabular-nums">{{ $item['count'] }}</span> {{ $item['countLabel'] }}
                                        </p>
                                    </div>

                                    <svg class="h-4 w-4 shrink-0 text-slate-400 transition duration-200 group-hover:translate-x-0.5 group-hover:text-slate-600 dark:text-slate-500 dark:group-hover:text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="m9 18 6-6-6-6" />
                                    </svg>
                                </a>
                            @endforeach
                        </div>
                    @endif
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
