<x-layouts.app title="Participants">
    <x-ui.page-header
        eyebrow="Guest list"
        title="Participants"
        description="The gathering roster imported from spreadsheets and participant sign-ups."
    >
        <x-slot:actions>
            @if ($canExport)
                <x-ui.button :href="route('participants.export', request()->query())" data-export-trigger>Export</x-ui.button>
            @endif
            @if ($canImport)
                <x-ui.button data-slide-over-open="participant-import-panel">Import spreadsheet</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if ($canImport)
        <x-participants.import-panel :runs="$runs" :show-import-panel="$showImportPanel" />
    @endif

    @if (! $hasAssignedBatch)
        <div class="mb-6 flex items-start gap-3 rounded-xl border border-amber-400/35 bg-amber-400/15 px-4 py-3 text-sm font-medium text-amber-900 backdrop-blur dark:text-amber-100">
            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 9v4M12 17h.01" />
                <path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
            </svg>
            <span>No batch is assigned to your account. Contact the Super Admin.</span>
        </div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-ui.stat-card
            label="Willing to attend"
            :value="$stats['willing']"
            tone="violet"
            hint="Primary, spouse and child marked Attending"
            info-panel="participant-stats-willing"
            data-stats-willing="{{ $stats['willing'] }}"
        />
        <x-ui.stat-card
            label="Confirmed"
            :value="$stats['confirmed']"
            tone="emerald"
            hint="Payment complete or ticket issued"
            info-panel="participant-stats-confirmed"
            data-stats-confirmed="{{ $stats['confirmed'] }}"
        />
        <x-ui.stat-card
            label="Tentative"
            :value="$stats['tentative']"
            tone="amber"
            hint="Not confirmed yet"
            info-panel="participant-stats-tentative"
            data-stats-tentative="{{ $stats['tentative'] }}"
        />
    </div>

    <section class="glass overflow-hidden">
        <form
            id="filters-form"
            method="GET"
            action="{{ route('participants.index') }}"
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
                    placeholder="Name, phone, NIC or email"
                    class="field mt-1.5"
                >
            </div>

            @if ($canFilterByBatch)
                <div>
                    <label for="batch" class="label">Batch</label>
                    <select id="batch" name="batch_id" class="field mt-1.5">
                        <option value="">All batches</option>
                        @foreach ($batches as $batch)
                            <option value="{{ $batch->id }}" @selected($filters['batchId'] === $batch->id)>{{ $batch->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label for="attendance" class="label">Attendance</label>
                <select id="attendance" name="attendance" class="field mt-1.5">
                    <option value="">All attendance</option>
                    @foreach (\App\Participation\Entities\AttendanceStatus::cases() as $option)
                        <option value="{{ $option->value }}" @selected($filters['attendance'] === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="status" class="label">Status</label>
                <select id="status" name="status" class="field mt-1.5">
                    <option value="">All statuses</option>
                    @foreach (\App\Participation\Entities\ParticipantProgressStatus::cases() as $option)
                        <option value="{{ $option->value }}" @selected($filters['status'] === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>

            <a href="{{ route('participants.index') }}" class="link pb-2.5 text-sm">Reset</a>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
                <thead class="table-head">
                    <tr>
                        <th scope="col" class="px-4 py-3">Participant</th>
                        <th scope="col" class="hidden px-4 py-3 sm:table-cell">Batch</th>
                        <th scope="col" class="hidden px-4 py-3 md:table-cell">Phone</th>
                        <th scope="col" class="px-4 py-3">Relations</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-300/30 dark:divide-white/5">
                    @forelse ($participants as $participant)
                        <tr
                            class="table-row cursor-pointer"
                            onclick="if (! event.target.closest('a, button, summary, input, textarea, select, form, details')) { window.location = '{{ route('participants.show', $participant) }}'; }"
                        >
                            <td class="px-4 py-3 align-top">
                                <div class="flex items-start gap-3">
                                    <x-ui.avatar :name="$participant->name" size="sm" class="mt-0.5" />

                                    <div class="min-w-0">
                                        <p class="font-display text-[0.95rem] font-semibold text-slate-900 dark:text-white">
                                            <a href="{{ route('participants.show', $participant) }}" class="transition hover:text-violet-700 dark:hover:text-violet-300">
                                                {{ $participant->name }}
                                            </a>
                                        </p>

                                        @if ($participant->call_name)
                                            <p class="text-xs text-slate-500 dark:text-slate-400">&ldquo;{{ $participant->call_name }}&rdquo;</p>
                                        @endif

                                        @if ($participant->email)
                                            <p class="max-w-[14rem] truncate text-xs text-slate-500 dark:text-slate-400">{{ $participant->email }}</p>
                                        @endif
                                    </div>
                                </div>
                            </td>

                            <td class="hidden px-4 py-3 align-top sm:table-cell">
                                @if ($participant->batch)
                                    <x-ui.badge tone="violet">{{ $participant->batch->name }}</x-ui.badge>
                                @else
                                    <span class="text-slate-400 dark:text-slate-500">&mdash;</span>
                                @endif
                            </td>

                            <td class="hidden px-4 py-3 align-top text-slate-600 dark:text-slate-300 md:table-cell">{{ $participant->phone ?? '—' }}</td>

                            <td class="px-4 py-3 align-top text-slate-600 dark:text-slate-300">
                                @if ($participant->relatedParticipants->isNotEmpty())
                                    {{ $participant->relatedParticipants->map(fn ($relation): string => $relation->name.' ('.$relation->relation?->label().')')->implode(', ') }}
                                @else
                                    <span class="text-slate-400 dark:text-slate-500">&mdash;</span>
                                @endif
                            </td>

                            <td class="px-4 py-3 align-top">
                                @php($progressStatus = $progressStatuses[$participant->getKey()])
                                <x-ui.badge :tone="$progressStatus->tone()" :data-participant-status="$progressStatus->value">
                                    {{ $progressStatus->label() }}
                                </x-ui.badge>
                            </td>

                            <td class="px-4 py-3 align-top text-right">
                                <a href="{{ route('participants.show', $participant) }}" class="link inline-block whitespace-nowrap text-xs">
                                    View details &rarr;
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-14 text-center">
                                <p class="font-display text-base font-semibold text-slate-700 dark:text-slate-200">No participants found</p>
                                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">No participants match the current filters.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($participants->hasPages())
            <div class="border-t border-slate-300/40 p-4 dark:border-white/10">
                {{ $participants->links() }}
            </div>
        @endif
    </section>

    @foreach ([
        ['id' => 'participant-stats-willing', 'title' => 'Willing to attend breakdown', 'metric' => 'willing', 'caption' => 'Primary, spouse and child marked Attending'],
        ['id' => 'participant-stats-confirmed', 'title' => 'Confirmed breakdown', 'metric' => 'confirmed', 'caption' => 'Payment complete or ticket issued'],
        ['id' => 'participant-stats-tentative', 'title' => 'Tentative breakdown', 'metric' => 'tentative', 'caption' => 'Not confirmed yet'],
    ] as $panel)
        <x-ui.slide-over id="{{ $panel['id'] }}" :title="$panel['title']" :description="$panel['caption']">
            <div class="space-y-5">
                <div class="relative overflow-hidden rounded-2xl border border-violet-500/25 bg-gradient-to-br from-violet-500/12 via-fuchsia-500/[0.06] to-transparent p-4 dark:border-violet-400/20">
                    <span aria-hidden="true" class="pointer-events-none absolute -right-6 -top-6 h-20 w-20 rounded-full bg-gradient-to-br from-purple-600 to-fuchsia-500 opacity-20 blur-2xl"></span>

                    <p class="text-[0.65rem] font-semibold uppercase tracking-[0.16em] text-violet-700 dark:text-violet-300">Total {{ $panel['metric'] }}</p>
                    <p class="mt-1 font-display text-3xl font-semibold tabular-nums text-slate-900 dark:text-white" data-breakdown-total="{{ $stats[$panel['metric']] }}">
                        {{ $stats[$panel['metric']] }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $panel['caption'] }}</p>
                </div>

                <div>
                    <div class="flex items-center justify-between gap-3 border-b border-slate-300/40 pb-2 text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-slate-500 dark:border-white/10 dark:text-slate-400">
                        <span>Batch</span>
                        <span>{{ ucfirst($panel['metric']) }}</span>
                    </div>

                    <ul class="divide-y divide-slate-300/30 dark:divide-white/5">
                        @forelse ($stats['rows'] as $row)
                            <li
                                class="flex items-start justify-between gap-4 py-3"
                                data-stats-batch-name="{{ $row['name'] }}"
                                data-stats-batch-willing="{{ $row['willing'] }}"
                                data-stats-batch-confirmed="{{ $row['confirmed'] }}"
                                data-stats-batch-tentative="{{ $row['tentative'] }}"
                            >
                                <div class="min-w-0">
                                    <p class="font-display text-sm font-semibold text-slate-900 dark:text-white">{{ $row['name'] }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                        {{ $row['willing'] }} willing &middot; {{ $row['confirmed'] }} confirmed &middot; {{ $row['tentative'] }} tentative
                                    </p>
                                </div>

                                <p class="shrink-0 text-sm font-semibold tabular-nums text-slate-900 dark:text-white">{{ $row[$panel['metric']] }}</p>
                            </li>
                        @empty
                            <li class="py-6 text-center text-sm text-slate-500 dark:text-slate-400">
                                No participants yet.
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
                            {{ count($stats['rows']) }} {{ count($stats['rows']) === 1 ? 'batch' : 'batches' }}
                        </p>
                    </div>
                    <p class="font-display text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ $stats[$panel['metric']] }}</p>
                </div>
            </x-slot:footer>
        </x-ui.slide-over>
    @endforeach
</x-layouts.app>
