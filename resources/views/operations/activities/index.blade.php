<x-layouts.app title="Operations">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-[0.65rem] font-semibold uppercase tracking-[0.24em] text-violet-700 dark:text-violet-300">Operations</p>
            <h1 class="mt-1 font-display text-3xl font-semibold tracking-tight text-slate-900 dark:text-white">Activities</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                Track budgets, vendors and every payment made for the gathering.
            </p>
        </div>

        @if ($canManage)
            <x-ui.button :href="route('operations.activities.create')">Add activity</x-ui.button>
        @endif
    </div>

    @if ($incomingTransfers->isNotEmpty())
        <x-fund-transfers.list
            title="Money sent to you"
            :transfers="$incomingTransfers"
            :show-batch="true"
            :show-actions="true"
            class="mb-6"
        />
    @endif

    @if ($activities->isEmpty())
        <x-ui.glass-card padding="p-8 text-center">
            <p class="text-sm text-slate-600 dark:text-slate-400">No activities yet.</p>
            @if ($canManage)
                <x-ui.button :href="route('operations.activities.create')" class="mt-4">Create the first activity</x-ui.button>
            @endif
        </x-ui.glass-card>
    @else
        <section class="glass overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
                    <thead class="table-head">
                        <tr>
                            <th scope="col" class="px-4 py-3">Activity</th>
                            <th scope="col" class="px-4 py-3">Scheduled</th>
                            <th scope="col" class="hidden px-4 py-3 md:table-cell">Vendor</th>
                            <th scope="col" class="px-4 py-3 text-right">Budget</th>
                            <th scope="col" class="px-4 py-3 text-right">Paid</th>
                            <th scope="col" class="px-4 py-3 text-right">Remaining</th>
                            <th scope="col" class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/60 dark:divide-white/5">
                        @foreach ($activities as $activity)
                            <tr class="align-top">
                                <td class="px-4 py-3">
                                    <a href="{{ route('operations.activities.show', $activity) }}" class="font-medium text-slate-900 hover:text-violet-700 dark:text-white dark:hover:text-violet-300">
                                        {{ $activity->name }}
                                    </a>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ $activity->organisers_count }} organiser{{ $activity->organisers_count === 1 ? '' : 's' }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                    {{ $activity->scheduled_at?->format('d M Y') ?? 'Not set' }}
                                </td>
                                <td class="hidden px-4 py-3 text-slate-600 md:table-cell dark:text-slate-300">
                                    {{ $activity->vendor?->name ?? '—' }}
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums text-slate-600 dark:text-slate-300">
                                    {{ number_format((float) $activity->budget_amount, 2) }}
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums text-slate-600 dark:text-slate-300">
                                    {{ number_format($activity->paidAmount(), 2) }}
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    @if ($activity->isOverBudget())
                                        <span class="font-medium text-rose-600 dark:text-rose-300">{{ number_format(abs($activity->budgetLeft()), 2) }} over</span>
                                    @else
                                        <span class="text-emerald-700 dark:text-emerald-300">{{ number_format($activity->budgetLeft(), 2) }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('operations.activities.show', $activity) }}" class="link text-sm">View</a>
                                    @if ($canManage)
                                        <a href="{{ route('operations.activities.edit', $activity) }}" class="link ml-3 text-sm">Edit</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-layouts.app>
