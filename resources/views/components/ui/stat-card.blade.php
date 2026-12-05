@props([
    'label',
    'value',
    'hint' => null,
    'tone' => 'violet',
    'info' => null,
    'infoPanel' => null,
])

@php
    $tones = [
        'violet' => 'from-purple-600 to-fuchsia-500',
        'amber' => 'from-amber-400 to-orange-500',
        'emerald' => 'from-emerald-500 to-teal-400',
        'sky' => 'from-sky-400 to-cyan-500',
        'rose' => 'from-rose-500 to-pink-500',
    ];

    $infoTones = [
        'violet' => 'from-purple-600 to-fuchsia-500 shadow-purple-600/40',
        'amber' => 'from-amber-400 to-orange-500 shadow-amber-500/40',
        'emerald' => 'from-emerald-500 to-teal-400 shadow-emerald-500/40',
        'sky' => 'from-sky-400 to-cyan-500 shadow-sky-500/40',
        'rose' => 'from-rose-500 to-pink-500 shadow-rose-500/40',
    ];

    $infoId = 'stat-info-'.uniqid();
@endphp

<div {{ $attributes->merge(['class' => 'glass relative p-5']) }}>
    <span aria-hidden="true" class="pointer-events-none absolute inset-0 overflow-hidden rounded-2xl">
        <span class="absolute -right-8 -top-8 h-24 w-24 rounded-full bg-gradient-to-br {{ $tones[$tone] ?? $tones['violet'] }} opacity-25 blur-2xl"></span>
    </span>

    <div class="flex items-start justify-between gap-3">
        <p class="text-[0.65rem] font-semibold uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">
            {{ $label }}
        </p>

        @if ($infoPanel)
            <button
                type="button"
                data-slide-over-open="{{ $infoPanel }}"
                aria-label="About {{ $label }}"
                aria-haspopup="dialog"
                class="flex h-6 w-6 shrink-0 cursor-pointer items-center justify-center rounded-full bg-gradient-to-br text-white shadow-lg ring-1 ring-white/50 transition duration-150 hover:scale-110 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-violet-500 dark:ring-white/20 dark:focus-visible:ring-offset-[#100d1c] {{ $infoTones[$tone] ?? $infoTones['violet'] }}"
            >
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="9.5" />
                    <path d="M12 11v5.5" />
                    <path d="M12 7.5h.01" />
                </svg>
            </button>
        @elseif ($info)
            <div class="group/info relative shrink-0">
                <button
                    type="button"
                    aria-label="About {{ $label }}"
                    aria-describedby="{{ $infoId }}"
                    class="flex h-6 w-6 cursor-pointer items-center justify-center rounded-full bg-gradient-to-br text-white shadow-lg ring-1 ring-white/50 transition duration-150 hover:scale-110 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-violet-500 dark:ring-white/20 dark:focus-visible:ring-offset-[#100d1c] {{ $infoTones[$tone] ?? $infoTones['violet'] }}"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="9.5" />
                        <path d="M12 11v5.5" />
                        <path d="M12 7.5h.01" />
                    </svg>
                </button>

                <div
                    id="{{ $infoId }}"
                    role="tooltip"
                    class="pointer-events-none absolute right-0 top-full z-20 mt-2 w-60 translate-y-1 rounded-xl border border-slate-300/60 bg-white/95 p-3 text-left text-[11px] font-medium leading-snug text-slate-700 opacity-0 shadow-xl shadow-slate-900/10 backdrop-blur-xl transition duration-150 group-hover/info:translate-y-0 group-hover/info:opacity-100 group-focus-within/info:translate-y-0 group-focus-within/info:opacity-100 dark:border-white/10 dark:bg-[#19162b]/95 dark:text-slate-200"
                >
                    {{ $info }}
                </div>
            </div>
        @endif
    </div>

    <p class="mt-2 font-display text-3xl font-semibold tabular-nums text-slate-900 dark:text-white">
        {{ $value }}
    </p>

    @if ($hint)
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</p>
    @endif
</div>
