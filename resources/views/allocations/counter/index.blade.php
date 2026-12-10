<x-layouts.app title="Counter">
    <x-ui.page-header
        eyebrow="Allocations"
        title="Counter"
        description="Scan a ticket and hand out its allocation."
    />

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

            <div class="mt-4 rounded-xl border border-slate-300/40 bg-white/40 px-3 py-2 text-xs leading-relaxed text-slate-600 dark:border-white/10 dark:bg-white/[0.03] dark:text-slate-300">
                <span class="font-semibold text-slate-800 dark:text-slate-100">{{ $details['attendeeCount'] }}</span>
                {{ $details['attendeeCount'] === 1 ? 'attendee' : 'attendees' }} on this ticket:
                {{ collect($ticket->attendees ?? [])->pluck('name')->join(', ') ?: 'none' }}
            </div>

            @if (! $ticketIsActive)
                <p class="mt-4 text-sm font-medium text-rose-600 dark:text-rose-300">
                    This ticket is deactivated, so nothing can be issued for it.
                </p>
            @endif
        </section>

        @if ($ticketIsActive)
            @php($totalRemaining = collect($details['rows'])->sum('remaining'))

            <section class="mt-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-display text-lg font-semibold text-slate-900 dark:text-white">Allocations</h2>

                    @if ($totalRemaining > 0)
                        <form method="POST" action="{{ route('allocations.counter.store') }}">
                            @csrf
                            <input type="hidden" name="ticket_number" value="{{ $ticket->ticket_number }}">
                            <input type="hidden" name="all" value="1">
                            <x-ui.button type="submit" variant="secondary">Issue all remaining</x-ui.button>
                        </form>
                    @endif
                </div>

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
            </section>
        @endif
    @endif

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
