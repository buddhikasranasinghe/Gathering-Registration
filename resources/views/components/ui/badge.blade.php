@props(['tone' => 'neutral'])

@php
    $tones = [
        'neutral' => 'bg-slate-500/10 text-slate-700 ring-slate-500/20 dark:bg-slate-400/10 dark:text-slate-300 dark:ring-slate-400/20',
        'violet' => 'bg-purple-500/12 text-purple-700 ring-purple-500/25 dark:bg-purple-500/15 dark:text-purple-200 dark:ring-purple-500/30',
        'sky' => 'bg-sky-500/12 text-sky-700 ring-sky-500/25 dark:bg-sky-500/15 dark:text-sky-200 dark:ring-sky-500/30',
        'emerald' => 'bg-emerald-500/12 text-emerald-700 ring-emerald-500/25 dark:bg-emerald-500/15 dark:text-emerald-400 dark:ring-emerald-500/30',
        'amber' => 'bg-amber-500/15 text-amber-800 ring-amber-500/30 dark:bg-amber-500/15 dark:text-amber-200 dark:ring-amber-500/30',
        'rose' => 'bg-rose-500/12 text-rose-700 ring-rose-500/25 dark:bg-rose-500/15 dark:text-rose-400 dark:ring-rose-500/30',
    ];

    $toneClasses = $tones[$tone] ?? $tones['neutral'];
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset {$toneClasses}"]) }}>
    {{ $slot }}
</span>
