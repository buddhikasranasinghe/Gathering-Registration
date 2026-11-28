@php
    $eventLabels = [
        'created' => 'Created',
        'updated' => 'Updated',
        'deleted' => 'Deleted',
        'assigned' => 'Organisers changed',
        'resent' => 'Ticket resent',
    ];
@endphp

<x-layouts.app title="Audit log">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-[0.65rem] font-semibold uppercase tracking-[0.24em] text-violet-700 dark:text-violet-300">Access</p>
            <h1 class="mt-1 font-display text-3xl font-semibold tracking-tight text-slate-900 dark:text-white">Audit log</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                Every recorded change, who made it, and what changed. This log is read-only and cannot be edited or deleted.
            </p>
        </div>

        <a href="{{ route('home') }}" class="link text-sm">Back to home</a>
    </div>

    <section class="glass overflow-hidden">
        <form
            id="audit-filters"
            method="GET"
            action="{{ route('audit.index') }}"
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
                    placeholder="Description or changed value"
                    class="field mt-1.5"
                >
            </div>

            <div>
                <label for="causer" class="label">User</label>
                <select id="causer" name="causer" class="field mt-1.5">
                    <option value="">All users</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected($filters['causer'] === $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="event" class="label">Action</label>
                <select id="event" name="event" class="field mt-1.5">
                    <option value="">All actions</option>
                    @foreach ($events as $event)
                        <option value="{{ $event }}" @selected($filters['event'] === $event)>
                            {{ $eventLabels[$event] ?? \Illuminate\Support\Str::headline($event) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="subject" class="label">Record</label>
                <select id="subject" name="subject" class="field mt-1.5">
                    <option value="">All records</option>
                    @foreach ($subjectTypes as $subjectType)
                        <option value="{{ $subjectType }}" @selected($filters['subject'] === $subjectType)>
                            {{ $subjectLabels[$subjectType] ?? \Illuminate\Support\Str::headline(class_basename($subjectType)) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="from" class="label">From</label>
                <input id="from" name="from" type="date" value="{{ $filters['from']?->toDateString() }}" class="field mt-1.5">
            </div>

            <div>
                <label for="to" class="label">To</label>
                <input id="to" name="to" type="date" value="{{ $filters['to']?->toDateString() }}" class="field mt-1.5">
            </div>

            <a href="{{ route('audit.index') }}" class="link pb-2.5 text-sm">Reset</a>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
                <thead class="table-head">
                    <tr>
                        <th scope="col" class="px-4 py-3">When</th>
                        <th scope="col" class="px-4 py-3">Who</th>
                        <th scope="col" class="px-4 py-3">Action</th>
                        <th scope="col" class="px-4 py-3">Record</th>
                        <th scope="col" class="px-4 py-3">Details</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-300/30 dark:divide-white/5">
                    @forelse ($logs as $log)
                        @php($entry = $entries[$log->id])
                        <tr class="table-row align-top">
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $log->created_at?->format('d M Y') }}
                                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $log->created_at?->format('H:i') }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-200">
                                {{ $log->actorName() }}
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.badge :tone="$log->event === 'deleted' ? 'rose' : ($log->event === 'created' ? 'emerald' : 'neutral')">
                                    {{ $log->actionLabel() }}
                                </x-ui.badge>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-200">
                                {{ $log->subjectLabel() }}
                                @if ($log->subject_id)
                                    <span class="text-xs text-slate-500 dark:text-slate-400">#{{ $log->subject_id }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $entry['sentence'] }}</p>

                                @if ($entry['context'] !== [])
                                    <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-600 dark:text-slate-400">
                                        @foreach ($entry['context'] as $label => $value)
                                            <span>{{ $label }}: <span class="font-medium text-slate-700 dark:text-slate-200">{{ $value }}</span></span>
                                            @if (! $loop->last)
                                                <span class="text-slate-400 dark:text-slate-600" aria-hidden="true">&middot;</span>
                                            @endif
                                        @endforeach
                                    </p>
                                @endif

                                @if ($entry['changes'] !== [])
                                    <details class="group mt-2">
                                        <summary class="inline-flex cursor-pointer list-none items-center gap-1.5 text-xs font-semibold text-violet-700 transition hover:text-violet-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:text-violet-300 dark:hover:text-violet-200 [&::-webkit-details-marker]:hidden">
                                            <span class="transition group-open:rotate-90" aria-hidden="true">&rsaquo;</span>
                                            View all changes
                                        </summary>

                                        <ul class="mt-2 space-y-1 border-l-2 border-slate-200 pl-3 text-xs text-slate-600 dark:border-white/10 dark:text-slate-300">
                                            @foreach ($entry['changes'] as $change)
                                                <li>
                                                    <span class="font-medium text-slate-800 dark:text-slate-100">{{ $change['field'] }}</span>:
                                                    <span class="text-rose-700 dark:text-rose-300">{{ $change['from'] }}</span>
                                                    <span class="text-slate-400 dark:text-slate-500" aria-hidden="true">&rarr;</span>
                                                    <span class="text-emerald-700 dark:text-emerald-300">{{ $change['to'] }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-14 text-center">
                                <p class="font-display text-base font-semibold text-slate-700 dark:text-slate-200">No audit entries found</p>
                                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">No changes match the current filters.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($logs->hasPages())
            <div class="border-t border-slate-300/40 p-4 dark:border-white/10">
                {{ $logs->links() }}
            </div>
        @endif
    </section>
</x-layouts.app>
