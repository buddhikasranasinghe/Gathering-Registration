<x-layouts.app title="Issued tickets">
    <x-ui.page-header
        eyebrow="Entitlements"
        title="Issued tickets"
        description="Read-only list of active tickets. Open a ticket to see who it covers and what was issued."
    />

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-ui.stat-card
            label="Expected"
            :value="$attendance['expected']"
            tone="violet"
            hint="Attending people covered by active tickets"
            info-panel="attendance-expected"
            data-attendance-expected="{{ $attendance['expected'] }}"
        />
        <x-ui.stat-card
            label="Attended"
            :value="$attendance['attended']"
            tone="emerald"
            hint="Marked as arrived at the counter"
            info-panel="attendance-attended"
            data-attendance-attended="{{ $attendance['attended'] }}"
        />
        <x-ui.stat-card
            label="Pending"
            :value="$attendance['pending']"
            tone="amber"
            hint="Expected but not arrived yet"
            info-panel="attendance-pending"
            data-attendance-pending="{{ $attendance['pending'] }}"
        />
    </div>

    <section class="glass overflow-hidden">
        <form
            method="GET"
            action="{{ route('allocations.tickets.index') }}"
            data-auto-filter
            class="flex flex-wrap items-end gap-3 border-b border-slate-300/40 p-4 dark:border-white/10 sm:p-5"
        >
            <div class="min-w-48 flex-1">
                <label for="search" class="label">Search</label>
                <input
                    id="search"
                    name="search"
                    type="search"
                    value="{{ $filters['search'] }}"
                    placeholder="Ticket number"
                    class="field mt-1.5"
                >
            </div>

            <a href="{{ route('allocations.tickets.index') }}" class="link pb-2.5 text-sm">Reset</a>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
                <thead class="table-head">
                    <tr>
                        <th scope="col" class="px-4 py-3">Ticket</th>
                        <th scope="col" class="px-4 py-3">Holder</th>
                        <th scope="col" class="px-4 py-3">Attendees</th>
                        <th scope="col" class="px-4 py-3">Issued</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-300/30 dark:divide-white/5">
                    @forelse ($tickets as $ticket)
                        @php
                            $attendees = $ticket->attendees ?? [];
                        @endphp
                        <tr
                            class="table-row cursor-pointer transition hover:bg-violet-500/[0.06] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-violet-500"
                            data-slide-over-open="ticket-detail-{{ $ticket->id }}"
                            data-slide-over-row
                            tabindex="0"
                            aria-haspopup="dialog"
                            aria-label="View details for ticket {{ $ticket->ticket_number }}"
                        >
                            <td class="px-4 py-3">
                                <p class="font-display font-semibold text-slate-900 dark:text-white">{{ $ticket->ticket_number }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-slate-800 dark:text-slate-100">{{ $ticket->participant?->name ?? '—' }}</p>

                                @if ($ticket->participant?->batch)
                                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $ticket->participant->batch->name }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.badge tone="violet">{{ count($attendees) }}</x-ui.badge>

                                @if ($attendees !== [])
                                    <p class="mt-1 max-w-[18rem] truncate text-xs text-slate-500 dark:text-slate-400">
                                        {{ collect($attendees)->pluck('name')->join(', ') }}
                                    </p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-500 dark:text-slate-400">
                                {{ $ticket->issued_at?->format('j M Y') ?? '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-14 text-center">
                                <p class="font-display text-base font-semibold text-slate-700 dark:text-slate-200">No active tickets found</p>
                                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                    {{ $filters['search'] !== '' ? 'No active tickets match that ticket number.' : 'Tickets will appear here once they are issued.' }}
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($tickets->hasPages())
            <div class="border-t border-slate-300/40 p-4 dark:border-white/10">
                {{ $tickets->links() }}
            </div>
        @endif
    </section>

    @foreach ([
        ['id' => 'attendance-expected', 'title' => 'Expected breakdown', 'metric' => 'expected', 'caption' => 'Attending people covered by active tickets'],
        ['id' => 'attendance-attended', 'title' => 'Attended breakdown', 'metric' => 'attended', 'caption' => 'People marked as arrived at the counter'],
        ['id' => 'attendance-pending', 'title' => 'Pending breakdown', 'metric' => 'pending', 'caption' => 'Expected people who have not arrived yet'],
    ] as $panel)
        <x-ui.slide-over id="{{ $panel['id'] }}" :title="$panel['title']" :description="$panel['caption']">
            <div class="space-y-5">
                <div class="relative overflow-hidden rounded-2xl border border-violet-500/25 bg-gradient-to-br from-violet-500/12 via-fuchsia-500/[0.06] to-transparent p-4 dark:border-violet-400/20">
                    <span aria-hidden="true" class="pointer-events-none absolute -right-6 -top-6 h-20 w-20 rounded-full bg-gradient-to-br from-purple-600 to-fuchsia-500 opacity-20 blur-2xl"></span>

                    <p class="text-[0.65rem] font-semibold uppercase tracking-[0.16em] text-violet-700 dark:text-violet-300">Total {{ $panel['metric'] }}</p>
                    <p class="mt-1 font-display text-3xl font-semibold tabular-nums text-slate-900 dark:text-white" data-breakdown-total="{{ $attendance[$panel['metric']] }}">
                        {{ $attendance[$panel['metric']] }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $panel['caption'] }}</p>
                </div>

                <div>
                    <div class="flex items-center justify-between gap-3 border-b border-slate-300/40 pb-2 text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:border-white/10 dark:text-slate-400">
                        <span>Batch</span>
                        <span>{{ ucfirst($panel['metric']) }}</span>
                    </div>

                    <ul class="divide-y divide-slate-300/30 dark:divide-white/5">
                        @forelse ($attendance['rows'] as $row)
                            <li
                                class="py-1"
                                data-batch-name="{{ $row['name'] }}"
                                data-batch-expected="{{ $row['expected'] }}"
                                data-batch-attended="{{ $row['attended'] }}"
                                data-batch-pending="{{ $row['pending'] }}"
                            >
                                <details class="group">
                                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 [&::-webkit-details-marker]:hidden">
                                        <div class="min-w-0">
                                            <p class="font-display text-sm font-semibold text-slate-900 dark:text-white">{{ $row['name'] }}</p>
                                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                                {{ $row['attended'] }} attended of {{ $row['expected'] }} expected
                                            </p>
                                        </div>

                                        <div class="flex shrink-0 items-center gap-2">
                                            <p class="text-sm font-semibold tabular-nums text-slate-900 dark:text-white">{{ $row[$panel['metric']] }}</p>
                                            <x-ui.icon name="chevron-down" class="h-4 w-4 text-slate-400 transition-transform group-open:rotate-180 dark:text-slate-500" />
                                        </div>
                                    </summary>

                                    <ul class="mb-2 ml-1 space-y-1.5 border-l border-slate-300/40 pl-3 dark:border-white/10">
                                        @forelse (collect($row['people'])->filter(fn (array $person): bool => match ($panel['metric']) {
                                            'attended' => $person['arrived'],
                                            'pending' => ! $person['arrived'],
                                            default => true,
                                        }) as $person)
                                            <li class="flex flex-wrap items-center justify-between gap-2 text-xs" data-panel-person="{{ $panel['metric'] }}:{{ $person['name'] }}">
                                                <span class="font-medium text-slate-700 dark:text-slate-200">{{ $person['name'] }}</span>

                                                <span class="flex items-center gap-2">
                                                    @if ($person['phone'] !== null)
                                                        <a href="tel:{{ $person['phone'] }}" class="link font-medium">{{ $person['phone'] }}</a>
                                                    @else
                                                        <span class="text-slate-400 dark:text-slate-500">No phone</span>
                                                    @endif

                                                    @if ($person['arrived'])
                                                        <x-ui.badge tone="emerald">Arrived</x-ui.badge>
                                                    @endif
                                                </span>
                                            </li>
                                        @empty
                                            <li class="text-xs text-slate-500 dark:text-slate-400">No people here.</li>
                                        @endforelse
                                    </ul>
                                </details>
                            </li>
                        @empty
                            <li class="py-6 text-center text-sm text-slate-500 dark:text-slate-400">
                                No attending people covered by active tickets yet.
                            </li>
                        @endforelse
                    </ul>
                </div>
            </div>

            <x-slot:footer>
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-900 dark:text-white">Total {{ $panel['metric'] }}</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ count($attendance['rows']) }} {{ count($attendance['rows']) === 1 ? 'batch' : 'batches' }}
                        </p>
                    </div>
                    <p class="font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ $attendance[$panel['metric']] }}</p>
                </div>
            </x-slot:footer>
        </x-ui.slide-over>
    @endforeach

    @foreach ($tickets as $ticket)
        @php
            $attendees = $ticket->attendees ?? [];
            $attendeeCount = count($attendees);
            $ticketIssues = $issuesByTicket->get($ticket->id, collect());
        @endphp

        <x-ui.slide-over
            id="ticket-detail-{{ $ticket->id }}"
            :title="$ticket->ticket_number"
            description="Who this ticket covers and what has been issued for it."
        >
            <div class="space-y-5">
                <div class="relative overflow-hidden rounded-2xl border border-violet-500/25 bg-gradient-to-br from-violet-500/12 via-fuchsia-500/[0.06] to-transparent p-4 dark:border-violet-400/20">
                    <span aria-hidden="true" class="pointer-events-none absolute -right-6 -top-6 h-20 w-20 rounded-full bg-gradient-to-br from-purple-600 to-fuchsia-500 opacity-20 blur-2xl"></span>

                    <p class="text-[0.65rem] font-semibold uppercase tracking-[0.16em] text-violet-700 dark:text-violet-300">Ticket</p>
                    <p class="mt-1 font-display text-2xl font-semibold text-slate-900 dark:text-white">{{ $ticket->ticket_number }}</p>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                        {{ $ticket->participant?->name ?? 'Unknown holder' }}
                        @if ($ticket->participant?->batch)
                            &middot; {{ $ticket->participant->batch->name }}
                        @endif
                    </p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        Issued {{ $ticket->issued_at?->format('j M Y') ?? '—' }}
                        &middot; {{ $attendeeCount }} {{ $attendeeCount === 1 ? 'attendee' : 'attendees' }}
                    </p>
                </div>

                <div>
                    <p class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Covered people</p>

                    <ul class="mt-2 divide-y divide-slate-300/30 dark:divide-white/5">
                        @forelse ($attendees as $attendee)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span class="text-sm font-medium text-slate-800 dark:text-slate-100">{{ $attendee['name'] ?? 'Unnamed' }}</span>

                                @if (! empty($attendee['relation']))
                                    <x-ui.badge tone="neutral">{{ $attendee['relation'] }}</x-ui.badge>
                                @endif
                            </li>
                        @empty
                            <li class="py-4 text-center text-sm text-slate-500 dark:text-slate-400">
                                No attendees recorded on this ticket.
                            </li>
                        @endforelse
                    </ul>
                </div>

                <div>
                    <p class="text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Allocations</p>

                    @if ($allocationTypes->isEmpty())
                        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">No active allocation types.</p>
                    @else
                        <ul class="mt-2 space-y-3">
                            @foreach ($allocationTypes as $allocationType)
                                @php
                                    $issue = $ticketIssues->firstWhere('allocation_type_id', $allocationType->id);
                                    $entitled = $allocationType->entitlementFor($attendeeCount);
                                    $issuedQuantity = (int) ($issue?->quantity ?? 0);
                                    $remaining = max(0, $entitled - $issuedQuantity);
                                @endphp

                                <li class="rounded-xl border border-slate-300/40 bg-white/40 p-3 dark:border-white/10 dark:bg-white/[0.03]" data-ticket-allocation="{{ $allocationType->id }}">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="font-display text-sm font-semibold text-slate-900 dark:text-white">{{ $allocationType->name }}</p>
                                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $allocationType->per_attendee_quantity }} per attendee</p>
                                        </div>

                                        <x-ui.badge :tone="$remaining > 0 ? 'amber' : 'emerald'">
                                            {{ $remaining > 0 ? $remaining.' left' : 'Complete' }}
                                        </x-ui.badge>
                                    </div>

                                    <dl class="mt-3 grid grid-cols-3 gap-2 text-center">
                                        <div class="rounded-lg bg-white/50 px-2 py-1.5 dark:bg-white/[0.04]">
                                            <dt class="text-[0.6rem] font-semibold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">Entitled</dt>
                                            <dd class="font-display text-sm font-semibold tabular-nums text-slate-900 dark:text-white" data-ticket-entitled="{{ $entitled }}">{{ $entitled }}</dd>
                                        </div>
                                        <div class="rounded-lg bg-white/50 px-2 py-1.5 dark:bg-white/[0.04]">
                                            <dt class="text-[0.6rem] font-semibold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">Issued</dt>
                                            <dd class="font-display text-sm font-semibold tabular-nums text-slate-900 dark:text-white" data-ticket-issued="{{ $issuedQuantity }}">{{ $issuedQuantity }}</dd>
                                        </div>
                                        <div class="rounded-lg bg-white/50 px-2 py-1.5 dark:bg-white/[0.04]">
                                            <dt class="text-[0.6rem] font-semibold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">Remaining</dt>
                                            <dd class="font-display text-sm font-semibold tabular-nums text-slate-900 dark:text-white" data-ticket-remaining="{{ $remaining }}">{{ $remaining }}</dd>
                                        </div>
                                    </dl>

                                    @if ($issue !== null)
                                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                            Issued by {{ $issue->issued_by_name ?? 'unknown' }}
                                            on {{ $issue->updated_at?->format('j M Y') }}
                                        </p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </x-ui.slide-over>
    @endforeach
</x-layouts.app>
