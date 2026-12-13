<x-layouts.app title="Counter">
    <x-ui.page-header
        eyebrow="Allocations"
        title="Counter"
        description="Scan a ticket, mark who came and hand out its allocation."
    />

    <div class="mb-4 grid gap-4 sm:grid-cols-3">
        <x-ui.stat-card
            label="Expected"
            :value="$attendance['expected']"
            tone="violet"
            hint="Attending people covered by active tickets"
            info-panel="counter-attendance-expected"
            data-attendance-expected="{{ $attendance['expected'] }}"
        />
        <x-ui.stat-card
            label="Arrived"
            :value="$attendance['attended']"
            tone="emerald"
            hint="Marked as arrived at the counter"
            info-panel="counter-attendance-arrived"
            data-attendance-arrived="{{ $attendance['attended'] }}"
        />
        <x-ui.stat-card
            label="Yet to arrive"
            :value="$attendance['pending']"
            tone="amber"
            hint="Expected people who have not arrived yet"
            info-panel="counter-attendance-pending"
            data-attendance-pending="{{ $attendance['pending'] }}"
        />
    </div>

    <section class="glass p-4 sm:p-5">
        <form method="GET" action="{{ route('allocations.counter.index') }}" class="flex flex-wrap items-end gap-3">
            <div class="min-w-48 flex-1">
                <label for="ticket" class="label">Ticket number</label>
                <input
                    id="ticket"
                    name="ticket"
                    type="text"
                    value="{{ $ticketNumber }}"
                    placeholder="Scan the QR code or type GATH-..."
                    autocomplete="off"
                    autofocus
                    class="field mt-1.5"
                    data-counter-ticket-input
                >
            </div>

            <x-ui.button type="submit">Find ticket</x-ui.button>

            <x-ui.button type="button" variant="secondary" data-qr-open="qr-scan-dialog">
                <x-ui.icon name="scan" class="mr-1.5 h-4 w-4" />
                Scan with camera
            </x-ui.button>
        </form>
    </section>

    @if ($ticketNumber !== '' && $details === null)
        <div class="mt-4 rounded-2xl border border-rose-400/40 bg-rose-500/10 px-4 py-3 text-sm font-medium text-rose-700 dark:border-rose-400/20 dark:text-rose-200">
            No ticket found for &ldquo;{{ $ticketNumber }}&rdquo;.
        </div>
    @endif

    @if ($details !== null)
        @php($ticket = $details['ticket'])
        @php($ticketIsActive = $ticket->isActive())

        <section class="glass mt-4 p-4 sm:p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[0.65rem] font-semibold uppercase tracking-[0.16em] text-violet-700 dark:text-violet-300">Ticket</p>
                    <p class="mt-1 font-display text-xl font-semibold text-slate-900 dark:text-white">{{ $ticket->ticket_number }}</p>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                        {{ $ticket->participant?->name ?? 'Unknown holder' }}
                        @if ($ticket->participant?->batch)
                            &middot; {{ $ticket->participant->batch->name }}
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($ticketIsActive)
                        <x-ui.badge tone="emerald">Active</x-ui.badge>
                    @else
                        <x-ui.badge tone="neutral">Deactivated</x-ui.badge>
                    @endif

                    <span class="text-xs text-slate-500 dark:text-slate-400">
                        Issued {{ $ticket->issued_at?->format('j M Y') ?? '—' }}
                    </span>
                </div>
            </div>

            @if (! $ticketIsActive)
                <p class="mt-4 text-sm font-medium text-rose-600 dark:text-rose-300">
                    This ticket is deactivated, so nothing can be issued for it.
                </p>
            @endif
        </section>

        @if ($ticketIsActive)
            <section class="glass mt-4 p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-display text-lg font-semibold text-slate-900 dark:text-white">Covered people</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400" data-counter-marked-summary>
                        {{ $details['markedCount'] }} of {{ $details['attendeeCount'] }} marked as arrived
                    </p>
                </div>

                <ul class="mt-2 divide-y divide-slate-300/30 dark:divide-white/5">
                    @foreach ($details['attendees'] as $attendee)
                        @php($attendeeParticipant = $attendee['participant'])
                        @php($emailStatus = $attendee['email'] !== null ? 'exists' : ($attendee['campus'] ? 'missing' : 'not-campus'))

                        <li class="py-3" data-counter-attendee="{{ $attendeeParticipant?->id }}" data-attendee-email-status="{{ $emailStatus }}">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ $attendee['name'] ?: 'Unnamed attendee' }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                        {{ $attendee['relation'] !== null ? ucfirst($attendee['relation']) : 'Ticket holder' }}
                                        @if ($attendee['email'])
                                            &middot; {{ $attendee['email'] }}
                                        @endif
                                    </p>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($attendeeParticipant === null)
                                        <x-ui.badge tone="neutral">No participant record</x-ui.badge>
                                    @elseif ($attendee['email'] !== null)
                                        <x-ui.badge tone="emerald">Email already exists</x-ui.badge>
                                    @elseif ($attendee['campus'])
                                        <x-ui.badge tone="amber">Need to collect email</x-ui.badge>
                                    @endif
                                </div>
                            </div>

                            @if ($attendeeParticipant !== null)
                                @if ($attendee['campus'] && $attendee['email'] === null)
                                    <form method="POST" action="{{ route('allocations.counter.attendees.email', $attendeeParticipant) }}" class="mt-2 flex flex-wrap items-center gap-2">
                                        @csrf
                                        <input type="hidden" name="ticket_number" value="{{ $ticket->ticket_number }}">
                                        <input
                                            name="email"
                                            type="email"
                                            required
                                            placeholder="name@example.com"
                                            aria-label="Email for {{ $attendee['name'] }}"
                                            class="field min-w-40 flex-1"
                                        >
                                        <x-ui.button type="submit" size="sm">Save &amp; mark arrived</x-ui.button>
                                    </form>
                                @else
                                    <div class="mt-2">
                                        <form method="POST" action="{{ route('allocations.counter.attendees.attendance', $attendeeParticipant) }}">
                                            @csrf
                                            <input type="hidden" name="ticket_number" value="{{ $ticket->ticket_number }}">
                                            <x-ui.button type="submit" size="sm" variant="primary">
                                                {{ $attendee['attended'] ? 'Arrived ✓' : 'Mark arrived' }}
                                            </x-ui.button>
                                        </form>
                                    </div>
                                @endif
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>

            @php($totalRemaining = collect($details['rows'])->sum('remaining'))

            <section class="mt-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-display text-lg font-semibold text-slate-900 dark:text-white">Allocations</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Quantities follow the {{ $details['markedCount'] }} {{ $details['markedCount'] === 1 ? 'person' : 'people' }} marked as arrived.
                        </p>
                    </div>

                    @if ($totalRemaining > 0)
                        <form method="POST" action="{{ route('allocations.counter.store') }}">
                            @csrf
                            <input type="hidden" name="ticket_number" value="{{ $ticket->ticket_number }}">
                            <input type="hidden" name="all" value="1">
                            <x-ui.button type="submit" variant="secondary">Issue all remaining</x-ui.button>
                        </form>
                    @endif
                </div>

                @if ($details['markedCount'] === 0)
                    <div class="glass p-6 text-center">
                        <p class="font-display text-base font-semibold text-slate-700 dark:text-slate-200">Mark who came first</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Allocations unlock once at least one covered person is marked as arrived.</p>
                    </div>
                @else
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @forelse ($details['rows'] as $row)
                            @php($allocationType = $row['allocationType'])

                            <div class="glass p-4" data-counter-allocation="{{ $allocationType->id }}">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="font-display text-sm font-semibold text-slate-900 dark:text-white">{{ $allocationType->name }}</p>
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $allocationType->per_attendee_quantity }} per attendee</p>
                                    </div>

                                    <x-ui.badge :tone="$row['remaining'] > 0 ? 'violet' : 'neutral'">{{ $row['remaining'] }} left</x-ui.badge>
                                </div>

                                <dl class="mt-3 grid grid-cols-3 gap-2 text-center">
                                    <div class="rounded-lg bg-white/50 px-2 py-1.5 dark:bg-white/[0.04]">
                                        <dt class="text-[0.6rem] font-semibold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">Entitled</dt>
                                        <dd class="font-display text-sm font-semibold tabular-nums text-slate-900 dark:text-white" data-counter-entitlement="{{ $row['entitlement'] }}">{{ $row['entitlement'] }}</dd>
                                    </div>
                                    <div class="rounded-lg bg-white/50 px-2 py-1.5 dark:bg-white/[0.04]">
                                        <dt class="text-[0.6rem] font-semibold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">Issued</dt>
                                        <dd class="font-display text-sm font-semibold tabular-nums text-slate-900 dark:text-white" data-counter-issued="{{ $row['issued'] }}">{{ $row['issued'] }}</dd>
                                    </div>
                                    <div class="rounded-lg bg-white/50 px-2 py-1.5 dark:bg-white/[0.04]">
                                        <dt class="text-[0.6rem] font-semibold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">Left</dt>
                                        <dd class="font-display text-sm font-semibold tabular-nums text-slate-900 dark:text-white" data-counter-remaining="{{ $row['remaining'] }}">{{ $row['remaining'] }}</dd>
                                    </div>
                                </dl>

                                @if ($row['ticketEntitlement'] !== $row['entitlement'])
                                    <p class="mt-2 text-[11px] text-slate-500 dark:text-slate-400">
                                        Ticket covers {{ $row['ticketEntitlement'] }}; {{ $row['entitlement'] }} available for those marked.
                                    </p>
                                @endif

                                @if ($row['remaining'] > 0)
                                    <form method="POST" action="{{ route('allocations.counter.store') }}" class="mt-3 flex flex-wrap items-end gap-2">
                                        @csrf
                                        <input type="hidden" name="ticket_number" value="{{ $ticket->ticket_number }}">
                                        <input type="hidden" name="allocation_type_id" value="{{ $allocationType->id }}">

                                        <div class="min-w-20 flex-1">
                                            <label for="quantity-{{ $allocationType->id }}" class="label">Quantity</label>
                                            <input
                                                id="quantity-{{ $allocationType->id }}"
                                                name="quantity"
                                                type="number"
                                                min="1"
                                                max="{{ $row['remaining'] }}"
                                                value="{{ $row['remaining'] }}"
                                                class="field mt-1"
                                            >
                                        </div>

                                        <x-ui.button type="submit">Issue</x-ui.button>
                                        <x-ui.button type="submit" name="all" value="1" variant="ghost">All</x-ui.button>
                                    </form>
                                @else
                                    <p class="mt-3 text-xs font-medium text-emerald-600 dark:text-emerald-300">Fully issued.</p>
                                @endif
                            </div>
                        @empty
                            <div class="glass p-6 text-center sm:col-span-2 xl:col-span-3">
                                <p class="font-display text-base font-semibold text-slate-700 dark:text-slate-200">No active allocation types</p>
                                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Add an allocation type before issuing anything at the counter.</p>
                            </div>
                        @endforelse
                    </div>
                @endif
            </section>
        @endif
    @endif

    @foreach ([
        ['id' => 'counter-attendance-expected', 'title' => 'Expected breakdown', 'metric' => 'expected', 'label' => 'Expected', 'caption' => 'Attending people covered by active tickets'],
        ['id' => 'counter-attendance-arrived', 'title' => 'Arrived breakdown', 'metric' => 'attended', 'label' => 'Arrived', 'caption' => 'People marked as arrived at the counter'],
        ['id' => 'counter-attendance-pending', 'title' => 'Yet to arrive breakdown', 'metric' => 'pending', 'label' => 'Yet to arrive', 'caption' => 'Expected people who have not arrived yet'],
    ] as $panel)
        <x-ui.slide-over id="{{ $panel['id'] }}" :title="$panel['title']" :description="$panel['caption']">
            <div class="space-y-5">
                <div class="relative overflow-hidden rounded-2xl border border-violet-500/25 bg-gradient-to-br from-violet-500/12 via-fuchsia-500/[0.06] to-transparent p-4 dark:border-violet-400/20">
                    <span aria-hidden="true" class="pointer-events-none absolute -right-6 -top-6 h-20 w-20 rounded-full bg-gradient-to-br from-purple-600 to-fuchsia-500 opacity-20 blur-2xl"></span>

                    <p class="text-[0.65rem] font-semibold uppercase tracking-[0.16em] text-violet-700 dark:text-violet-300">Total {{ strtolower($panel['label']) }}</p>
                    <p class="mt-1 font-display text-3xl font-semibold tabular-nums text-slate-900 dark:text-white" data-breakdown-total="{{ $attendance[$panel['metric']] }}">
                        {{ $attendance[$panel['metric']] }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $panel['caption'] }}</p>
                </div>

                <div>
                    <div class="flex items-center justify-between gap-3 border-b border-slate-300/40 pb-2 text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:border-white/10 dark:text-slate-400">
                        <span>Batch</span>
                        <span>{{ $panel['label'] }}</span>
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
                                                {{ $row['attended'] }} arrived of {{ $row['expected'] }} expected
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
                        <p class="text-sm font-semibold text-slate-900 dark:text-white">Total {{ strtolower($panel['label']) }}</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ count($attendance['rows']) }} {{ count($attendance['rows']) === 1 ? 'batch' : 'batches' }}
                        </p>
                    </div>
                    <p class="font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ $attendance[$panel['metric']] }}</p>
                </div>
            </x-slot:footer>
        </x-ui.slide-over>
    @endforeach

    <dialog id="qr-scan-dialog" class="dialog w-[min(28rem,calc(100vw-2rem))]">
        <div class="p-5">
            <h2 class="font-display text-lg font-semibold text-slate-900 dark:text-white">Scan ticket QR</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Point the camera at the QR code printed on the ticket.</p>

            <div class="mt-4 overflow-hidden rounded-xl bg-black/80">
                <video data-qr-video class="aspect-square w-full object-cover"></video>
            </div>

            <p data-qr-error class="mt-3 hidden text-sm font-medium text-rose-600 dark:text-rose-300"></p>

            <div class="mt-4 flex justify-end">
                <x-ui.button type="button" variant="ghost" data-qr-close>Cancel</x-ui.button>
            </div>
        </div>
    </dialog>
</x-layouts.app>
