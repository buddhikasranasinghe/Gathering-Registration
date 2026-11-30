<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name') }}</title>
    <script>
        (function () {
            try {
                var stored = localStorage.getItem('theme');
                var dark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
                document.documentElement.classList.toggle('dark', dark);
            } catch (error) {}
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full font-sans text-slate-900 antialiased dark:text-slate-100">
    <div class="event-canvas" aria-hidden="true">
        <span class="orb orb-indigo"></span>
        <span class="orb orb-fuchsia"></span>
        <span class="orb orb-violet"></span>
    </div>

    <div class="min-h-full lg:pl-[240px]">
        {{-- Sticky top area: mobile top bar and impersonation banner --}}
        <div class="sticky top-0 z-30">
            {{-- Mobile top bar --}}
            <header class="glass-bar lg:hidden">
                <div class="flex items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <a href="{{ route('home') }}" class="group flex min-w-0 items-center gap-2.5">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-purple-700 to-purple-500 font-display text-sm font-bold text-white shadow-lg shadow-purple-600/25 transition group-hover:scale-105">
                            R
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate font-display text-base font-semibold tracking-tight text-gradient">{{ config('app.name') }}</span>
                            <span class="mt-0.5 block text-[0.6rem] font-medium uppercase tracking-[0.2em] text-slate-500 dark:text-slate-400">Gathering</span>
                        </span>
                    </a>

                    <button
                        type="button"
                        data-sidebar-toggle
                        aria-controls="app-sidebar-drawer"
                        aria-expanded="false"
                        aria-label="Open navigation"
                        class="btn-icon border border-slate-300/60 bg-white/60 text-slate-600 shadow-sm backdrop-blur hover:bg-white hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-white"
                    >
                        <x-ui.icon name="menu" class="h-5 w-5" />
                    </button>
                </div>
            </header>

            <x-ui.impersonation-banner />
        </div>

        {{-- Persistent desktop sidebar --}}
        <aside class="app-sidebar hidden lg:fixed lg:inset-y-0 lg:left-0 lg:z-40 lg:flex lg:w-[240px] lg:flex-col">
            <x-ui.app-sidebar />
        </aside>

        {{-- Mobile off-canvas sidebar --}}
        <div
            id="app-sidebar-drawer"
            data-sidebar-drawer
            data-open="false"
            class="fixed inset-0 z-50 hidden lg:hidden"
        >
            <div class="absolute inset-0 bg-slate-950/60 backdrop-blur-sm" data-sidebar-backdrop aria-hidden="true"></div>

            <aside
                data-sidebar-panel
                role="dialog"
                aria-modal="true"
                aria-label="Main navigation"
                class="app-sidebar absolute inset-y-0 left-0 flex w-[264px] max-w-[85vw] -translate-x-full flex-col shadow-2xl transition-transform duration-200 ease-out"
            >
                <x-ui.app-sidebar dismissible />
            </aside>
        </div>

        <x-ui.alerts placement="app" />

        <main class="mx-auto w-full max-w-[1600px] px-4 py-8 sm:px-6 sm:py-10 lg:px-8">
            {{ $slot }}
        </main>

        <footer class="mx-auto w-full max-w-[1600px] px-4 pb-10 pt-2 text-center text-xs text-slate-500 sm:px-6 lg:px-8 dark:text-slate-500">
            {{ config('app.name') }} &middot; {{ now()->year }} &middot; See you there.
        </footer>
    </div>
</body>
</html>
