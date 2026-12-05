<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Maintenance | {{ config('app.name') }}</title>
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
<body class="flex min-h-full flex-col items-center justify-center px-4 py-10 font-sans text-slate-900 antialiased dark:text-slate-100">
    <div class="event-canvas" aria-hidden="true">
        <span class="orb orb-indigo"></span>
        <span class="orb orb-fuchsia"></span>
        <span class="orb orb-violet"></span>
    </div>

    <button
        type="button"
        data-theme-toggle
        aria-label="Toggle dark mode"
        aria-pressed="false"
        class="btn-icon fixed right-4 top-4 z-30 border border-white/60 bg-white/50 text-slate-600 shadow-sm backdrop-blur hover:bg-white/80 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-white"
    >
        <svg class="theme-icon-moon h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z" />
        </svg>
        <svg class="theme-icon-sun h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="4" />
            <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" />
        </svg>
    </button>

    <main class="w-full max-w-md animate-rise">
        <div class="mb-8 text-center">
            <div class="inline-flex flex-col items-center gap-3">
                <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-purple-700 to-purple-500 font-display text-xl font-bold text-white shadow-xl shadow-purple-600/30">
                    R
                </span>
                <span class="font-display text-3xl font-semibold tracking-tight text-gradient">{{ config('app.name') }}</span>
            </div>
            <p class="mt-3 text-sm text-slate-600 dark:text-slate-400">A gathering to remember.</p>
        </div>

        <div class="glass p-7 text-center sm:p-8">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-amber-100 text-amber-600 ring-1 ring-amber-200/80 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-400/20">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z" />
                </svg>
            </div>

            <p class="mt-5 text-[0.65rem] font-semibold uppercase tracking-[0.18em] text-amber-700 dark:text-amber-300">
                Under maintenance
            </p>

            <h1 class="mt-3 font-display text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">
                අපි පොඩි නඩත්තුවක් කරමින් ඉන්නවා
            </h1>

            <p class="mt-4 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                පද්ධතිය දැනට නඩත්තු කටයුතු සඳහා තාවකාලිකව භාවිතා කළ නොහැක. වැඩ අවසන් වූ පසු දැනුම් දෙන්නම්. අපහසුතාවයට කණගාටුයි.
            </p>

            <div class="my-5 h-px bg-gradient-to-r from-transparent via-slate-300/80 to-transparent dark:via-white/15"></div>

            <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-400">
                The app is temporarily unavailable due to maintenance. We’ll let you know once it’s back up. Sorry for the inconvenience.
            </p>

            <p class="mt-5 inline-flex items-center gap-2 rounded-full border border-violet-200/80 bg-violet-50 px-3 py-1.5 text-xs font-medium text-violet-700 dark:border-violet-400/20 dark:bg-violet-500/10 dark:text-violet-300">
                <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-violet-500"></span>
                Please check back soon
            </p>
        </div>

        <p class="mt-8 text-center text-xs text-slate-500 dark:text-slate-500">
            BackToRuhuna &middot; 2026
        </p>
    </main>
</body>
</html>
