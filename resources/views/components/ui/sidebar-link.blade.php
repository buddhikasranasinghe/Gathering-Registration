@props(['href', 'icon', 'active' => false])

<a
    href="{{ $href }}"
    @class(['sidebar-link', 'sidebar-link-active' => $active])
    @if ($active) aria-current="page" @endif
>
    <x-ui.icon :name="$icon" class="sidebar-link-icon" />
    <span class="flex-1 truncate">{{ $slot }}</span>

    @if ($active)
        <span class="sidebar-active-dot" aria-hidden="true"></span>
    @endif
</a>
