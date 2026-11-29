@props([
    'tabs' => [],
    'active' => null,
    'label' => 'Page sections',
    'idPrefix' => 'section',
])

<div {{ $attributes->merge(['class' => 'tab-list']) }} role="tablist" aria-label="{{ $label }}">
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
