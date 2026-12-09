<x-layouts.app title="Issued tickets">
    <x-ui.page-header
        eyebrow="Entitlements"
        title="Issued tickets"
        description="Read-only list of active tickets. Use the Allocations page for per-allocation quantities."
    />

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
                        @php($attendees = $ticket->attendees ?? [])
                        <tr class="table-row">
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
</x-layouts.app>
