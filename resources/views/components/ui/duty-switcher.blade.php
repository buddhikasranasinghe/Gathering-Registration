@props(['user'])

@php
    $duties = $user->availableDuties();
    $activeDuty = $user->activeDuty();

    if ($activeDuty === null) {
        $activeLabel = 'Switch duty';
    } elseif (count($duties) > 1) {
        $activeLabel = 'Acting as '.$user->dutyLabel($activeDuty);
    } else {
        $activeLabel = $user->dutyLabel($activeDuty);
    }
@endphp

@if (count($duties) > 0)
    <details class="relative mt-2" data-duty-switcher>
        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl border border-slate-300/60 bg-white/60 px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm backdrop-blur transition hover:bg-white hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:border-white/10 dark:bg-white/[0.04] dark:text-slate-200 dark:hover:bg-white/[0.08] dark:hover:text-white [&::-webkit-details-marker]:hidden">
            <span class="h-2 w-2 shrink-0 rounded-full bg-emerald-400 shadow-[0_0_8px_rgba(52,211,153,0.7)]"></span>
            <span class="min-w-0 flex-1 truncate">{{ $activeLabel }}</span>
            <svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m7 15 5 5 5-5M7 9l5-5 5 5" />
            </svg>
        </summary>

        <div class="absolute bottom-full left-0 z-50 mb-2 w-full rounded-2xl border border-slate-300/60 bg-white/95 p-3 shadow-xl shadow-slate-900/10 backdrop-blur-xl dark:border-white/10 dark:bg-[#19162b]/95">
            <div class="px-1 pb-2">
                <p class="text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-500 dark:text-slate-400">Switch duty</p>
            </div>

            <div class="space-y-1">
                @foreach ($duties as $duty)
                    @php($isActive = $activeDuty === $duty)

                    <form method="POST" action="{{ route('duty.switch') }}">
                        @csrf
                        <input type="hidden" name="duty" value="{{ $duty->value }}">

                        <button
                            type="submit"
                            @class([
                                'flex w-full items-center gap-2 rounded-xl border px-3 py-2 text-left text-xs font-semibold transition',
                                'border-violet-500/40 bg-violet-500/10 text-violet-800 dark:text-violet-100' => $isActive,
                                'border-transparent text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-white/5' => ! $isActive,
                            ])
                        >
                            <span class="flex h-4 w-4 shrink-0 items-center justify-center">
                                @if ($isActive)
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="m5 12 5 5L20 7" />
                                    </svg>
                                @endif
                            </span>

                            <span class="min-w-0 flex-1 truncate">{{ $duty->label() }}</span>

                            @if ($duty === \App\Identity\Entities\Duty::BatchTreasurer && $user->batch !== null)
                                <span class="shrink-0 text-[10px] font-medium text-slate-500 dark:text-slate-400">{{ $user->batch->name }}</span>
                            @endif

                            @if ($isActive)
                                <span class="shrink-0 rounded-full bg-violet-500/15 px-2 py-0.5 text-[9px] font-bold uppercase tracking-wide text-violet-700 dark:text-violet-200">Active</span>
                            @endif
                        </button>
                    </form>
                @endforeach

                @if ($activeDuty !== null)
                    <form method="POST" action="{{ route('duty.switch') }}">
                        @csrf
                        <input type="hidden" name="duty" value="{{ \App\Identity\Entities\Duty::DEFAULT_VALUE }}">

                        <button
                            type="submit"
                            class="flex w-full items-center gap-2 rounded-xl border border-transparent px-3 py-2 text-left text-xs font-semibold text-slate-700 transition hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-white/5"
                        >
                            <span class="flex h-4 w-4 shrink-0 items-center justify-center">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="m15 18-6-6 6-6" />
                                </svg>
                            </span>

                            <span class="min-w-0 flex-1 truncate">Back to home</span>
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </details>
@endif
