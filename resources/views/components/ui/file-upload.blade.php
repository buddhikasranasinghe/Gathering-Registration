@props([
    'id' => null,
    'name' => null,
    'label' => null,
    'help' => null,
    'accept' => null,
    'multiple' => false,
    'maxFiles' => null,
    'maxBytes' => 5 * 1024 * 1024,
    'uploadUrl' => null,
    'keyInput' => null,
    'nameField' => null,
    'form' => null,
    'value' => null,
    'required' => false,
    'disabled' => false,
    'prompt' => 'Click to upload or drag and drop',
])

@php
    $inputId = $id ?? 'upload-'.\Illuminate\Support\Str::uuid();
    $statusId = $inputId.'-upload-status';
    $isDirect = $uploadUrl !== null;
    $existingValue = $isDirect && ! is_array($value) && $value !== null && $value !== '';
@endphp

<div {{ $attributes->merge(['class' => 'space-y-1.5']) }} data-file-upload>
    @if ($label)
        <label for="{{ $inputId }}" class="label">{{ $label }}</label>
    @endif

    <div
        data-upload-dropzone
        @class([
            'flex flex-wrap items-center gap-3 rounded-xl border border-dashed border-slate-300/70 bg-white/45 px-3 py-2.5 transition',
            'hover:border-violet-400/70 hover:bg-violet-500/[0.06]',
            'dark:border-white/15 dark:bg-white/[0.03] dark:hover:border-violet-400/50 dark:hover:bg-violet-500/[0.08]',
            'cursor-pointer' => ! $disabled,
            'cursor-not-allowed opacity-60' => $disabled,
        ])
    >
        <button
            type="button"
            data-upload-choose
            @disabled($disabled)
            aria-label="Choose file{{ $multiple ? 's' : '' }}"
            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-violet-500/15 text-violet-600 transition hover:bg-violet-500/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-violet-500/20 dark:text-violet-300 dark:hover:bg-violet-500/30"
        >
            <x-ui.icon name="upload" class="h-5 w-5" />
        </button>

        <span class="text-sm text-slate-500 dark:text-slate-400">{{ $prompt }}</span>

        <input
            id="{{ $inputId }}"
            type="file"
            @if (! $isDirect)
                name="{{ $name }}"
            @endif
            @if ($form)
                form="{{ $form }}"
            @endif
            @if ($accept)
                accept="{{ $accept }}"
            @endif
            @if ($multiple)
                multiple
            @endif
            @required($required)
            @disabled($disabled)
            class="sr-only"
            data-file-input
            @if ($isDirect)
                data-direct-upload
                data-upload-url="{{ $uploadUrl }}"
                data-upload-key-name="{{ $name }}"
                data-upload-name-name="{{ $nameField }}"
                data-upload-key-input="{{ $keyInput }}"
                data-upload-status="{{ $statusId }}"
                data-upload-form="{{ $form }}"
            @endif
            data-max-bytes="{{ $maxBytes }}"
            data-max-files="{{ $maxFiles }}"
            data-upload-multiple="{{ $multiple ? 'true' : 'false' }}"
        >
    </div>

    <ul id="{{ $inputId }}-files" data-upload-list class="space-y-2" hidden></ul>

    <p
        id="{{ $statusId }}"
        data-upload-status-text
        class="text-xs font-medium text-slate-500 dark:text-slate-400"
        role="status"
        aria-live="polite"
        hidden
    ></p>

    @if ($help)
        <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400">{{ $help }}</p>
    @endif

    <div data-upload-hidden>
        @if ($existingValue)
            <input
                type="hidden"
                name="{{ $name }}"
                value="{{ $value }}"
                @if ($form)
                    form="{{ $form }}"
                @endif
                data-upload-existing-value
            >
        @endif
    </div>

    <template data-upload-item-template>
        <li class="flex items-center gap-4 rounded-xl border border-slate-300/70 bg-white/45 px-4 py-3 dark:border-white/10 dark:bg-white/[0.03]">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-violet-400/25 bg-violet-500/10 text-violet-600 dark:border-violet-400/20 dark:bg-violet-500/15 dark:text-violet-300">
                <span data-upload-item-icon="image" class="hidden">
                    <x-ui.icon name="image" class="h-5 w-5" />
                </span>
                <span data-upload-item-icon="file">
                    <x-ui.icon name="file-text" class="h-5 w-5" />
                </span>
            </span>

            <div class="min-w-0 flex-1">
                <p data-upload-item-name class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100"></p>
                <p data-upload-item-meta class="mt-1 text-xs text-slate-500 dark:text-slate-400"></p>
            </div>

            <button
                type="button"
                data-upload-item-remove
                class="inline-flex shrink-0 items-center gap-2 rounded-lg border border-slate-300/70 bg-white/55 px-3 py-2 text-sm font-semibold text-slate-600 transition hover:border-rose-300 hover:bg-rose-500/10 hover:text-rose-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:border-rose-400/40 dark:hover:text-rose-200"
            >
                <x-ui.icon name="trash" class="h-4 w-4" />
                <span>Remove</span>
            </button>
        </li>
    </template>
</div>
