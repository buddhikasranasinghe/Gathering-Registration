@props([
    'tabs' => [],
    'active' => null,
    'label' => 'Page sections',
    'idPrefix' => 'section',
])

<nav {{ $attributes->merge(['class' => 'glass overflow-hidden']) }} aria-label="{{ $label }}">
    <div class="flex gap-1 overflow-x-auto p-2 sm:p-3">
        @foreach ($tabs as $tab)
            <a
                href="{{ $tab['url'] }}"
                role="tab"
                id="{{ $idPrefix }}-tab-{{ $tab['key'] }}"
                aria-controls="{{ $idPrefix }}-panel-{{ $tab['key'] }}"
                aria-selected="{{ $active === $tab['key'] ? 'true' : 'false' }}"
                class="tab-button {{ $active === $tab['key'] ? 'tab-button-active' : '' }}"
            >
                {{ $tab['label'] }}
            </a>
        @endforeach
    </div>
</nav>
