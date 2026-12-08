@php
    $latestRun = $runs->first();
@endphp

<x-ui.slide-over
    id="participant-import-panel"
    title="Spreadsheet import"
    description="Upload a CSV or Excel file and review previous import runs."
    :auto-open="$showImportPanel"
    :scrollable="false"
>
    <div class="flex h-full min-h-0 flex-col">
        <section class="shrink-0 space-y-3">
            <div>
                <h3 class="label">Upload spreadsheet</h3>
                <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                    Use a CSV or XLSX file up to 5 MB. Batch values must match an Excel mapper name in Batches.
                </p>
            </div>

            @if (session('status'))
                <div class="rounded-lg border border-emerald-400/30 bg-emerald-500/10 px-3 py-2 text-sm font-medium text-emerald-800 dark:border-emerald-400/20 dark:text-emerald-200">
                    {{ session('status') }}
                </div>
            @endif

            @error('file_key')
                <p class="rounded-lg border border-rose-400/30 bg-rose-500/10 px-3 py-2 text-sm font-medium text-rose-800 dark:border-rose-400/20 dark:text-rose-200">
                    {{ $message }}
                </p>
            @enderror

            @if ($latestRun?->isActive())
                <p data-import-running class="rounded-lg border border-violet-400/30 bg-violet-500/10 px-3 py-2 text-sm font-medium text-violet-800 dark:border-violet-400/20 dark:text-violet-200">
                    The import is running. This panel refreshes automatically.
                </p>
            @endif

            <form method="POST" action="{{ route('participants.import') }}" class="space-y-3">
                @csrf

                <x-ui.file-upload
                    id="import-file"
                    name="file_key"
                    name-field="file_name"
                    accept=".xlsx,.csv"
                    :required="true"
                    :max-bytes="5 * 1024 * 1024"
                    :upload-url="route('participants.import.upload-url')"
                    :disabled="$latestRun?->isActive()"
                />

                <x-ui.button type="submit" class="w-full" :disabled="$latestRun?->isActive()">
                    {{ $latestRun?->isActive() ? 'Import in progress…' : 'Import spreadsheet' }}
                </x-ui.button>
            </form>
        </section>

        <section data-import-history class="mt-7 flex min-h-0 flex-1 flex-col border-t border-slate-300/40 pt-5 dark:border-white/10">
            <div class="flex shrink-0 items-baseline justify-between gap-3">
                <h3 class="label">Import history</h3>
                <span class="text-[0.65rem] font-semibold uppercase tracking-[0.18em] text-slate-400 dark:text-slate-500">
                    Latest {{ $runs->count() }}
                </span>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto pb-2 pr-1">
                @forelse ($runs as $run)
                    @php
                        $statusTone = match ($run->status->value) {
                            'running' => 'violet',
                            'completed' => 'emerald',
                            'failed' => 'rose',
                            default => 'neutral',
                        };
                    @endphp

                    <article class="glass-soft mt-3 p-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">
                                    {{ $run->source_name ?: 'Unnamed import' }}
                                </p>
                                <p class="mt-0.5 text-[0.7rem] tabular-nums text-slate-500 dark:text-slate-400">
                                    {{ $run->created_at->format('M j, Y, g:i A') }}
                                </p>
                            </div>

                            <x-ui.badge :tone="$statusTone">{{ $run->status->label() }}</x-ui.badge>
                        </div>

                        <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 text-xs">
                            <div class="min-w-0">
                                <dt class="text-slate-500 dark:text-slate-400">Requested by</dt>
                                <dd class="mt-0.5 truncate font-medium text-slate-700 dark:text-slate-200">
                                    {{ $run->requestedBy?->name ?? 'System' }}
                                </dd>
                            </div>

                            <div class="col-span-2 min-w-0">
                                <dt class="text-slate-500 dark:text-slate-400">Result</dt>
                                <dd class="mt-0.5 font-medium text-slate-700 dark:text-slate-200">
                                    @if ($run->isCompleted())
                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                            @foreach ([
                                                ['key' => 'added', 'label' => 'added', 'count' => $run->added_count, 'rows' => $run->added_rows],
                                                ['key' => 'updated', 'label' => 'updated', 'count' => $run->updated_count, 'rows' => $run->updated_rows],
                                                ['key' => 'unchanged', 'label' => 'unchanged', 'count' => $run->unchanged_count, 'rows' => null],
                                                ['key' => 'skipped', 'label' => 'skipped', 'count' => $run->skipped_count, 'rows' => null],
                                            ] as $item)
                                                @if ($item['rows'])
                                                    <details class="group min-w-0 open:basis-full" data-close-on-escape>
                                                        <summary class="inline-flex cursor-pointer list-none items-center gap-1 hover:text-violet-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:hover:text-violet-300 [&::-webkit-details-marker]:hidden">
                                                            {{ $item['count'] }} {{ $item['label'] }}
                                                            <x-ui.icon name="chevron-down" class="h-3.5 w-3.5 transition-transform group-open:rotate-180" />
                                                        </summary>

                                                        <ul class="mt-2 space-y-2 rounded-xl border border-slate-300/50 bg-white/60 p-3 text-xs dark:border-white/10 dark:bg-white/[0.03]">
                                                            @foreach ($item['rows'] as $row)
                                                                @if ($item['key'] === 'updated')
                                                                    <li class="space-y-0.5">
                                                                        <p class="break-words text-rose-600 line-through decoration-rose-400/60 dark:text-rose-300">{{ $row['before'] }}</p>
                                                                        <p class="break-words text-emerald-700 dark:text-emerald-300">{{ $row['after'] }}</p>
                                                                        @if (($row['changes'] ?? []) !== [])
                                                                            <p class="break-words text-[0.7rem] text-slate-500 dark:text-slate-400">{{ implode(' · ', $row['changes']) }}</p>
                                                                        @endif
                                                                    </li>
                                                                @else
                                                                    <li class="break-words">{{ $row }}</li>
                                                                @endif
                                                            @endforeach
                                                        </ul>
                                                    </details>
                                                @else
                                                    <span>{{ $item['count'] }} {{ $item['label'] }}</span>
                                                @endif
                                            @endforeach
                                        </div>
                                    @elseif ($run->hasFailed())
                                        Import failed
                                    @else
                                        In progress
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        @if ($run->hasFailed())
                            <p class="mt-3 rounded-md border border-rose-400/30 bg-rose-500/10 px-3 py-2 text-xs font-medium text-rose-800 dark:border-rose-400/20 dark:text-rose-200">
                                {{ $run->failure_reason ?? 'The import failed.' }}
                            </p>
                        @endif

                        @if ($run->isCompleted() && $run->skipped_rows)
                            <details class="mt-3 text-xs text-slate-600 dark:text-slate-400">
                                <summary class="cursor-pointer font-semibold text-slate-700 dark:text-slate-300">
                                    Skipped rows ({{ count($run->skipped_rows) }})
                                </summary>
                                <ul class="mt-2 list-disc space-y-1 pl-4">
                                    @foreach ($run->skipped_rows as $skipped)
                                        <li>Row {{ $skipped['row'] }}: {{ $skipped['reason'] }}</li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </article>
                @empty
                    <p class="glass-soft mt-3 px-3 py-4 text-center text-sm text-slate-500 dark:text-slate-400">
                        No spreadsheet has been imported yet.
                    </p>
                @endforelse
            </div>
        </section>
    </div>
</x-ui.slide-over>
