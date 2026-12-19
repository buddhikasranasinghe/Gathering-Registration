<x-layouts.app title="Reports">
    <x-ui.page-header
        eyebrow="Insights"
        title="Reports"
        description="Downloadable reports across the gathering."
    />

    <section class="grid gap-4 sm:grid-cols-2">
        <div class="glass flex flex-col justify-between gap-5 p-5">
            <div>
                <p class="text-[0.65rem] font-semibold uppercase tracking-[0.18em] text-violet-700 dark:text-violet-300">Attendance</p>
                <h2 class="mt-1 font-display text-lg font-semibold text-slate-900 dark:text-white">
                    Event family &amp; attendance register
                </h2>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                    Every participant grouped with their partner and children, with batch, household payment total and attendance.
                </p>
            </div>

            <div>
                <x-ui.button :href="route('reports.participant-register.export')">Download Excel</x-ui.button>
            </div>
        </div>
    </section>
</x-layouts.app>
