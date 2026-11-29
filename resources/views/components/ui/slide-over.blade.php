@props([
    'id',
    'title',
    'description' => null,
    'autoOpen' => false,
    'scrollable' => true,
])

<dialog
    id="{{ $id }}"
    {{ $attributes->merge(['class' => 'slide-over']) }}
    data-open="false"
    @if ($autoOpen) data-slide-over-auto-open @endif
    aria-labelledby="{{ $id }}-title"
    @if ($description) aria-describedby="{{ $id }}-description" @endif
>
    <div class="flex h-full flex-col">
        <header class="flex items-start justify-between gap-4 border-b border-slate-300/40 px-5 py-4 dark:border-white/10">
            <div class="min-w-0">
                <h2 id="{{ $id }}-title" class="font-display text-lg font-semibold tracking-tight text-slate-900 dark:text-white">
                    {{ $title }}
                </h2>

                @if ($description)
                    <p id="{{ $id }}-description" class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                        {{ $description }}
                    </p>
                @endif
            </div>

            <button
                type="button"
                data-slide-over-close
                aria-label="Close panel"
                class="btn-icon-sm border border-slate-300/60 bg-white/60 text-slate-600 hover:bg-white hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-white"
            >
                <x-ui.icon name="close" />
            </button>
        </header>

        <div @class([
            'min-h-0 flex-1 px-5 py-5',
            'overflow-y-auto' => $scrollable,
            'overflow-hidden' => ! $scrollable,
        ])>
            {{ $slot }}
        </div>

        @isset($footer)
            <footer class="border-t border-slate-300/40 px-5 py-4 dark:border-white/10">
                {{ $footer }}
            </footer>
        @endisset
    </div>
</dialog>
