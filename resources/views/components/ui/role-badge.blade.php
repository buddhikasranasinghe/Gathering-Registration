@props(['role', 'label' => null, 'size' => 'md'])

@php
    $classes = match ($role) {
        \App\Identity\Entities\UserRole::SuperAdmin => 'bg-purple-500/15 text-purple-700 ring-purple-500/30 dark:bg-purple-500/15 dark:text-purple-200 dark:ring-purple-500/30',
        \App\Identity\Entities\UserRole::MainTreasurer => 'bg-emerald-500/15 text-emerald-700 ring-emerald-500/30 dark:bg-emerald-500/15 dark:text-emerald-400 dark:ring-emerald-500/30',
        \App\Identity\Entities\UserRole::Admin => 'bg-sky-500/15 text-sky-700 ring-sky-500/30 dark:bg-sky-500/15 dark:text-sky-200 dark:ring-sky-500/30',
        \App\Identity\Entities\UserRole::Counter => 'bg-amber-500/15 text-amber-700 ring-amber-500/30 dark:bg-amber-500/15 dark:text-amber-200 dark:ring-amber-500/30',
        default => 'bg-slate-500/10 text-slate-600 ring-slate-500/20 dark:bg-slate-400/10 dark:text-slate-300 dark:ring-slate-400/20',
    };

    $sizes = [
        'sm' => 'px-1.5 py-0.5 text-[10px]',
        'md' => 'px-2.5 py-1 text-xs',
    ];

    $sizeClasses = $sizes[$size] ?? $sizes['md'];
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center whitespace-nowrap rounded-full font-semibold ring-1 ring-inset backdrop-blur {$sizeClasses} {$classes}"]) }}>
    {{ $label ?? $role->label() }}
</span>
