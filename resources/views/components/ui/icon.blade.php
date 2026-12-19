@props(['name' => 'home'])

<svg {{ $attributes->merge([
    'class' => 'h-4 w-4 shrink-0',
    'viewBox' => '0 0 24 24',
    'fill' => 'none',
    'stroke' => 'currentColor',
    'stroke-width' => '1.8',
    'stroke-linecap' => 'round',
    'stroke-linejoin' => 'round',
    'aria-hidden' => 'true',
]) }}>
    @switch($name)
        @case('home')
            <path d="M3 10.5 12 3l9 7.5" />
            <path d="M5 9.5V21h14V9.5" />
            <path d="M9.5 21v-6h5v6" />
            @break

        @case('participants')
            <path d="M16 19v-1.5a5 5 0 0 0-5-5H7a5 5 0 0 0-5 5V19" />
            <path d="M9 9.5a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" />
            <path d="M22 19v-1.5a5 5 0 0 0-3.5-4.77" />
            <path d="M16 2.13a4 4 0 0 1 0 7.75" />
            @break

        @case('batches')
            <path d="M3.5 7.5h17" />
            <path d="M5 7.5V20h14V7.5" />
            <path d="M4 3.5h16l1 4H3l1-4Z" />
            <path d="M10 11.5h4" />
            @break

        @case('treasury')
            <rect x="2.5" y="5.5" width="19" height="13" rx="2" />
            <path d="M2.5 9.5h19" />
            <path d="M6 14.5h4" />
            @break

        @case('reports')
            <path d="M4 20h16" />
            <path d="M7 20v-6M12 20V8M17 20v-9" />
            <path d="m5 9 5-4 4 2.5L19 4" />
            @break

        @case('operations')
            <rect x="3.5" y="5.5" width="17" height="15" rx="2" />
            <path d="M8 3.5v4M16 3.5v4M3.5 10.5h17" />
            <path d="M8 14.5h2M14 14.5h2M8 17.5h2" />
            @break

        @case('allocations')
            <path d="M4 7.5h16v2.8a2.7 2.7 0 0 0 0 5.4v2.8H4v-2.8a2.7 2.7 0 0 0 0-5.4V7.5Z" />
            <path d="M14.5 7.5v3M14.5 13.5v3" />
            @break

        @case('ticket')
            <path d="M4 6.5h16v3a2.5 2.5 0 0 0 0 5v3H4v-3a2.5 2.5 0 0 0 0-5v-3Z" />
            <path d="M14.5 6.5v11" />
            @break

        @case('info')
            <circle cx="12" cy="12" r="9.5" />
            <path d="M12 11v5.5" />
            <path d="M12 7.5h.01" />
            @break

        @case('scan')
            <path d="M4 8V5.5A1.5 1.5 0 0 1 5.5 4H8M16 4h2.5A1.5 1.5 0 0 1 20 5.5V8M20 16v2.5a1.5 1.5 0 0 1-1.5 1.5H16M8 20H5.5A1.5 1.5 0 0 1 4 18.5V16" />
            <path d="M4 12h16" />
            @break

        @case('users')
            <path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" />
            <path d="M4.5 20.5v-1a6 6 0 0 1 6-6h3a6 6 0 0 1 6 6v1" />
            @break

        @case('audit')
            <path d="M9 4.5h6" />
            <path d="M9 4.5a2 2 0 0 0-2 2V20h10V6.5a2 2 0 0 0-2-2" />
            <path d="M9 10h6M9 13.5h6M9 17h4" />
            @break

        @case('logout')
            <path d="M9 4.5H5.5A1.5 1.5 0 0 0 4 6v12a1.5 1.5 0 0 0 1.5 1.5H9" />
            <path d="M14 8.5 17.5 12 14 15.5" />
            <path d="M17.5 12H7.5" />
            @break

        @case('menu')
            <path d="M4 7h16M4 12h16M4 17h16" />
            @break

        @case('close')
            <path d="M6 6l12 12M18 6 6 18" />
            @break

        @case('impersonate')
            <path d="M13 19v-1.5a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4V19" />
            <circle cx="7.5" cy="6.5" r="3.5" />
            <path d="M16.5 8 20 11.5m0 0-3.5 3.5M20 11.5h-8" />
            @break

        @case('upload')
            <path d="M12 15.5V4.5" />
            <path d="m7.5 9 4.5-4.5L16.5 9" />
            <path d="M4.5 14.5v3A2.5 2.5 0 0 0 7 20h10a2.5 2.5 0 0 0 2.5-2.5v-3" />
            @break

        @case('image')
            <rect x="3.5" y="4.5" width="17" height="15" rx="2.5" />
            <circle cx="9" cy="9.5" r="1.5" />
            <path d="m4.5 17 4.5-4.5 3 3 3-2.5 4.5 4" />
            @break

        @case('file-text')
            <path d="M6.5 3.5h7L18 8v12.5H6.5Z" />
            <path d="M13.5 3.5V8H18" />
            <path d="M9 12h6M9 15.5h6" />
            @break

        @case('trash')
            <path d="M3.5 6.5h17M9 6.5V4.5h6v2M18.5 6.5l-1 14h-11l-1-14" />
            <path d="M10 11v5M14 11v5" />
            @break

        @case('eye')
            <path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" />
            <circle cx="12" cy="12" r="2.8" />
            @break

        @case('chevron-down')
            <path d="m6 9 6 6 6-6" />
            @break

        @default
            <circle cx="12" cy="12" r="9" />
    @endswitch
</svg>
