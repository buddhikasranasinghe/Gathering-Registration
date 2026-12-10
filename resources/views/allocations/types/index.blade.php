<x-layouts.app title="Allocations">
    <x-ui.page-header
        eyebrow="Entitlements"
        title="Allocations"
        description="Define what each ticket is entitled to. Quantities are calculated per attending person on the ticket."
    >
        <x-slot:actions>
            <x-ui.button type="button" data-slide-over-open="allocation-type-form" data-allocation-type-form-mode="create">Add allocation type</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">
        Calculated from <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $breakdown['activeTickets'] }}</span> active
        {{ $breakdown['activeTickets'] === 1 ? 'ticket' : 'tickets' }} covering
        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ number_format($breakdown['coveredPeople']) }}</span> attending
        {{ $breakdown['coveredPeople'] === 1 ? 'person' : 'people' }}.
    </p>

    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @forelse ($allocationTypes as $allocationType)
            @php
                $needed = $allocationType->entitlementFor($breakdown['coveredPeople']);
                $issued = $breakdown['issued'][$allocationType->id]['total'] ?? 0;
                $remaining = max(0, $needed - $issued);
                $progress = $needed > 0 ? min(100, (int) round($issued / $needed * 100)) : ($issued > 0 ? 100 : 0);
            @endphp

            <article class="glass flex flex-col gap-4 p-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="font-display text-lg font-semibold text-slate-900 dark:text-white">{{ $allocationType->name }}</h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $allocationType->per_attendee_quantity }} per attendee</p>
                    </div>

                    <div class="flex items-center gap-2">
                        @if ($allocationType->is_active)
                            <x-ui.badge tone="emerald">Active</x-ui.badge>
                        @else
                            <x-ui.badge tone="neutral">Inactive</x-ui.badge>
                        @endif

                        <button
                            type="button"
                            data-slide-over-open="allocation-breakdown-{{ $allocationType->id }}"
                            aria-label="Batch breakdown for {{ $allocationType->name }}"
                            aria-haspopup="dialog"
                            class="flex h-6 w-6 shrink-0 cursor-pointer items-center justify-center rounded-full bg-gradient-to-br from-purple-600 to-fuchsia-500 text-white shadow-lg shadow-purple-600/40 ring-1 ring-white/50 transition duration-150 hover:scale-110 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 focus-visible:ring-offset-2 dark:ring-white/20 dark:focus-visible:ring-offset-[#100d1c]"
                        >
                            <x-ui.icon name="info" class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>

                <dl class="grid grid-cols-3 gap-2">
                    <div class="glass-soft p-3">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.18em] text-slate-500 dark:text-slate-400">Needed</dt>
                        <dd class="mt-1 font-display text-xl font-semibold tabular-nums text-slate-900 dark:text-white" data-needed="{{ $needed }}">{{ number_format($needed) }}</dd>
                    </div>

                    <div class="glass-soft p-3">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.18em] text-slate-500 dark:text-slate-400">Issued</dt>
                        <dd class="mt-1 font-display text-xl font-semibold tabular-nums text-violet-700 dark:text-violet-300" data-issued="{{ $issued }}">{{ number_format($issued) }}</dd>
                    </div>

                    <div class="glass-soft p-3">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-[0.18em] text-slate-500 dark:text-slate-400">Remaining</dt>
                        <dd class="mt-1 font-display text-xl font-semibold tabular-nums {{ $remaining > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-300' }}" data-remaining="{{ $remaining }}">{{ number_format($remaining) }}</dd>
                    </div>
                </dl>

                <div class="h-2 overflow-hidden rounded-full bg-slate-500/10 dark:bg-white/10" role="img" aria-label="Issued {{ $issued }} of {{ $needed }} needed">
                    <span class="block h-full rounded-full bg-gradient-to-r from-violet-500 to-fuchsia-500" style="width: {{ $progress }}%"></span>
                </div>

                <div class="mt-auto flex items-center justify-between gap-3 border-t border-slate-300/40 pt-4 dark:border-white/10">
                    <button
                        type="button"
                        class="link text-sm"
                        data-slide-over-open="allocation-type-form"
                        data-allocation-type-form-mode="edit"
                        data-action="{{ route('allocations.types.update', $allocationType) }}"
                        data-allocation-type-id="{{ $allocationType->id }}"
                        data-name="{{ $allocationType->name }}"
                        data-per-attendee="{{ $allocationType->per_attendee_quantity }}"
                    >Edit</button>

                    <form method="POST" action="{{ route('allocations.types.toggle', $allocationType) }}">
                        @csrf
                        @method('PATCH')

                        <button type="submit" class="link text-sm">
                            {{ $allocationType->is_active ? 'Deactivate' : 'Activate' }}
                        </button>
                    </form>
                </div>
            </article>
        @empty
            <div class="glass px-4 py-14 text-center sm:col-span-2 xl:col-span-3">
                <p class="font-display text-base font-semibold text-slate-700 dark:text-slate-200">No allocation types yet</p>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Add the first allocation type to start defining ticket entitlements.</p>
            </div>
        @endforelse
    </section>

    @foreach ($allocationTypes as $allocationType)
        @php
            $totalNeeded = $allocationType->entitlementFor($breakdown['coveredPeople']);
            $totalIssued = $breakdown['issued'][$allocationType->id]['total'] ?? 0;
        @endphp

        <x-ui.slide-over
            id="allocation-breakdown-{{ $allocationType->id }}"
            :title="$allocationType->name.' breakdown'"
            description="Batch-wise attending people covered by active tickets."
        >
            <div data-tabs data-tabs-track-url="false">
                <div role="tablist" aria-label="{{ $allocationType->name }} breakdown sections" class="tab-list">
                    <button
                        type="button"
                        role="tab"
                        id="allocation-needed-tab-{{ $allocationType->id }}"
                        data-tab="needed"
                        aria-controls="allocation-needed-panel-{{ $allocationType->id }}"
                        aria-selected="true"
                        tabindex="0"
                        class="tab-button tab-button-active"
                    >
                        Needed
                    </button>
                    <button
                        type="button"
                        role="tab"
                        id="allocation-issued-tab-{{ $allocationType->id }}"
                        data-tab="issued"
                        aria-controls="allocation-issued-panel-{{ $allocationType->id }}"
                        aria-selected="false"
                        tabindex="-1"
                        class="tab-button"
                    >
                        Issued
                    </button>
                </div>

                <div
                    data-panel="needed"
                    role="tabpanel"
                    id="allocation-needed-panel-{{ $allocationType->id }}"
                    aria-labelledby="allocation-needed-tab-{{ $allocationType->id }}"
                    class="mt-4 space-y-5"
                >
                    <div class="relative overflow-hidden rounded-2xl border border-violet-500/25 bg-gradient-to-br from-violet-500/12 via-fuchsia-500/[0.06] to-transparent p-4 dark:border-violet-400/20">
                        <span aria-hidden="true" class="pointer-events-none absolute -right-6 -top-6 h-20 w-20 rounded-full bg-gradient-to-br from-purple-600 to-fuchsia-500 opacity-20 blur-2xl"></span>

                        <p class="text-[0.65rem] font-semibold uppercase tracking-[0.16em] text-violet-700 dark:text-violet-300">Total needed</p>
                        <p class="mt-1 font-display text-3xl font-semibold tabular-nums text-slate-900 dark:text-white" data-breakdown-total="{{ $totalNeeded }}">
                            {{ number_format($totalNeeded) }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            {{ number_format($breakdown['coveredPeople']) }} attending
                            {{ $breakdown['coveredPeople'] === 1 ? 'person' : 'people' }} across
                            {{ $breakdown['activeTickets'] }} active {{ $breakdown['activeTickets'] === 1 ? 'ticket' : 'tickets' }}
                            &middot; {{ $allocationType->per_attendee_quantity }} per attendee
                        </p>
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-3 border-b border-slate-300/40 pb-2 text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:border-white/10 dark:text-slate-400">
                            <span>Batch</span>
                            <span>Needed</span>
                        </div>

                        <ul class="divide-y divide-slate-300/30 dark:divide-white/5">
                            @forelse ($breakdown['rows'] as $row)
                                @php
                                    $rowNeeded = $allocationType->entitlementFor($row['people']);
                                @endphp

                                <li
                                    class="flex items-start justify-between gap-4 py-3"
                                    data-batch-people="{{ $row['people'] }}"
                                    data-batch-tickets="{{ $row['tickets'] }}"
                                    data-batch-needed="{{ $rowNeeded }}"
                                >
                                    <div class="min-w-0">
                                        <p class="font-display text-sm font-semibold text-slate-900 dark:text-white">{{ $row['name'] }}</p>
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                            {{ $row['people'] }} attending {{ $row['people'] === 1 ? 'person' : 'people' }}
                                            &middot; {{ $row['tickets'] }} active {{ $row['tickets'] === 1 ? 'ticket' : 'tickets' }}
                                        </p>
                                    </div>

                                    <p class="shrink-0 text-sm font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($rowNeeded) }}</p>
                                </li>
                            @empty
                                <li class="py-6 text-center text-sm text-slate-500 dark:text-slate-400">
                                    No active tickets yet.
                                </li>
                            @endforelse
                        </ul>
                    </div>
                </div>

                <div
                    data-panel="issued"
                    role="tabpanel"
                    id="allocation-issued-panel-{{ $allocationType->id }}"
                    aria-labelledby="allocation-issued-tab-{{ $allocationType->id }}"
                    class="mt-4 space-y-5"
                    hidden
                >
                    <div class="relative overflow-hidden rounded-2xl border border-violet-500/25 bg-gradient-to-br from-violet-500/12 via-fuchsia-500/[0.06] to-transparent p-4 dark:border-violet-400/20">
                        <span aria-hidden="true" class="pointer-events-none absolute -right-6 -top-6 h-20 w-20 rounded-full bg-gradient-to-br from-purple-600 to-fuchsia-500 opacity-20 blur-2xl"></span>

                        <p class="text-[0.65rem] font-semibold uppercase tracking-[0.16em] text-violet-700 dark:text-violet-300">Total issued</p>
                        <p class="mt-1 font-display text-3xl font-semibold tabular-nums text-slate-900 dark:text-white" data-breakdown-issued-total="{{ $totalIssued }}">
                            {{ number_format($totalIssued) }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            @if ($totalIssued > 0)
                                Handed out at the counter so far.
                            @else
                                Nothing has been issued yet.
                            @endif
                        </p>
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-3 border-b border-slate-300/40 pb-2 text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:border-white/10 dark:text-slate-400">
                            <span>Batch</span>
                            <span>Remaining</span>
                        </div>

                        <ul class="divide-y divide-slate-300/30 dark:divide-white/5">
                            @forelse ($breakdown['rows'] as $row)
                                @php
                                    $rowNeeded = $allocationType->entitlementFor($row['people']);
                                    $rowIssued = $breakdown['issued'][$allocationType->id]['batches'][$row['batchId'] === null ? 'unassigned' : (string) $row['batchId']] ?? 0;
                                    $rowRemaining = max(0, $rowNeeded - $rowIssued);
                                @endphp

                                <li
                                    class="flex items-start justify-between gap-4 py-3"
                                    data-batch-issued="{{ $rowIssued }}"
                                    data-batch-remaining="{{ $rowRemaining }}"
                                >
                                    <div class="min-w-0">
                                        <p class="font-display text-sm font-semibold text-slate-900 dark:text-white">{{ $row['name'] }}</p>
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                            {{ $rowIssued }} issued of {{ $rowNeeded }} needed
                                        </p>
                                    </div>

                                    <p class="shrink-0 text-sm font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($rowRemaining) }}</p>
                                </li>
                            @empty
                                <li class="py-6 text-center text-sm text-slate-500 dark:text-slate-400">
                                    No active tickets yet.
                                </li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            </div>

            <x-slot:footer>
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-900 dark:text-white">Total needed</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ count($breakdown['rows']) }} {{ count($breakdown['rows']) === 1 ? 'batch' : 'batches' }}
                        </p>
                    </div>
                    <p class="font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($totalNeeded) }}</p>
                </div>
            </x-slot:footer>
        </x-ui.slide-over>
    @endforeach

    @php
        $formAllocationType = old('_allocation_type_id')
            ? $allocationTypes->firstWhere('id', (int) old('_allocation_type_id'))
            : null;
        $formMode = $formAllocationType ? 'edit' : 'create';
    @endphp

    <x-ui.slide-over
        id="allocation-type-form"
        :title="$formMode === 'edit' ? 'Edit allocation type' : 'Add allocation type'"
        description="Set the per-attendee entitlement for this allocation."
        :auto-open="$errors->any()"
    >
        <form
            id="allocation-type-form-fields"
            method="POST"
            action="{{ $formAllocationType ? route('allocations.types.update', $formAllocationType) : route('allocations.types.store') }}"
            data-create-action="{{ route('allocations.types.store') }}"
            class="space-y-5"
        >
            @csrf
            <input type="hidden" name="_form_mode" value="{{ $formMode }}">
            <input type="hidden" name="_allocation_type_id" value="{{ $formAllocationType?->id }}">
            @if ($formAllocationType)
                @method('PATCH')
            @endif
            @include('allocations.types._form', ['allocationType' => $formAllocationType])
        </form>

        <x-slot:footer>
            <div class="flex flex-wrap items-center justify-end gap-3">
                <x-ui.button type="button" variant="ghost" data-slide-over-close>Cancel</x-ui.button>
                <x-ui.button type="submit" form="allocation-type-form-fields">{{ $formMode === 'edit' ? 'Save changes' : 'Create allocation type' }}</x-ui.button>
            </div>
        </x-slot:footer>
    </x-ui.slide-over>
</x-layouts.app>
