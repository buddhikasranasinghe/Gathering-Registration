@props([
    'title' => 'Handover history',
    'transfers' => [],
    'showBatch' => false,
    'showActivity' => false,
    'showDirection' => false,
    'showActions' => false,
    'confirmable' => true,
    'emptyMessage' => 'No handovers recorded.',
])

@php
    $transfers = collect($transfers);
    $columnCount = 9 + ($showBatch ? 1 : 0) + ($showActivity ? 1 : 0) + ($showDirection ? 1 : 0) + ($showActions ? 1 : 0);
@endphp

<section {{ $attributes->merge(['class' => 'glass overflow-hidden']) }}>
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-300/40 p-4 dark:border-white/10 sm:p-5">
        <h2 class="font-display text-lg font-semibold tracking-tight text-slate-900 dark:text-white">{{ $title }}</h2>
        <span class="text-xs font-medium text-slate-500 dark:text-slate-400">
            {{ $transfers->count() }} {{ \Illuminate\Support\Str::plural('handover', $transfers->count()) }}
        </span>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
            <thead class="table-head">
                <tr>
                    <th scope="col" class="px-4 py-3">Date</th>
                    @if ($showBatch)
                        <th scope="col" class="px-4 py-3">Batch</th>
                    @endif
                    @if ($showActivity)
                        <th scope="col" class="px-4 py-3">Activity</th>
                    @endif
                    @if ($showDirection)
                        <th scope="col" class="px-4 py-3">Movement</th>
                    @endif
                    <th scope="col" class="px-4 py-3">From</th>
                    <th scope="col" class="px-4 py-3">To</th>
                    <th scope="col" class="px-4 py-3 text-right">Amount</th>
                    <th scope="col" class="px-4 py-3">Method</th>
                    <th scope="col" class="px-4 py-3">Reference</th>
                    <th scope="col" class="px-4 py-3">Receipt</th>
                    <th scope="col" class="px-4 py-3">Status</th>
                    @if ($showActions)
                        <th scope="col" class="px-4 py-3 text-right">Actions</th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-300/30 dark:divide-white/5">
                @forelse ($transfers as $fundTransfer)
                    <tr class="align-top">
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                            {{ $fundTransfer->handed_over_at?->format('d M Y') ?? '—' }}
                        </td>
                        @if ($showBatch)
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $fundTransfer->batch?->name ?? '—' }}
                            </td>
                        @endif
                        @if ($showActivity)
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $fundTransfer->activity?->name ?? '—' }}
                            </td>
                        @endif
                        @if ($showDirection)
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $fundTransfer->direction?->label() ?? '—' }}
                            </td>
                        @endif
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $fundTransfer->fromUserName() }}</td>
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $fundTransfer->toUserName() }}</td>
                        <td class="px-4 py-3 text-right font-display font-semibold tabular-nums text-slate-900 dark:text-white">
                            {{ number_format((float) $fundTransfer->amount, 2) }}
                        </td>
                        <td class="px-4 py-3"><x-ui.badge tone="neutral">{{ $fundTransfer->method->label() }}</x-ui.badge></td>
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-300" title="{{ $fundTransfer->note ?? '' }}">
                            {{ $fundTransfer->reference ?? '—' }}
                        </td>
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                            @if ($fundTransfer->hasReceipt())
                                <a href="{{ route('fund-transfers.receipt', $fundTransfer) }}" class="link text-xs">View</a>
                            @else
                                &mdash;
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <x-ui.badge :tone="$fundTransfer->status->badgeTone()">{{ $fundTransfer->status->label() }}</x-ui.badge>
                        </td>
                        @if ($showActions)
                            <td class="px-4 py-3 text-right">
                                @if ($fundTransfer->isPending() && $confirmable && auth()->id() === $fundTransfer->to_user_id)
                                    <form method="POST" action="{{ route('fund-transfers.confirm', $fundTransfer) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="link text-xs">Confirm</button>
                                    </form>
                                    <form method="POST" action="{{ route('fund-transfers.reject', $fundTransfer) }}" class="ml-3 inline">
                                        @csrf
                                        <button type="submit" class="text-xs font-medium text-rose-600 hover:text-rose-700 dark:text-rose-300">Reject</button>
                                    </form>
                                @elseif ($fundTransfer->isPending() && auth()->id() === $fundTransfer->from_user_id)
                                    <form method="POST" action="{{ route('fund-transfers.cancel', $fundTransfer) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="text-xs font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400">Cancel</button>
                                    </form>
                                @else
                                    <span class="text-slate-400 dark:text-slate-500">&mdash;</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $columnCount }}" class="px-4 py-12 text-center text-sm text-slate-500 dark:text-slate-400">
                            {{ $emptyMessage }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
