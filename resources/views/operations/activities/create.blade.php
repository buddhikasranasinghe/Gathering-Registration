<x-layouts.app title="Add activity">
    <div class="mb-6">
        <a href="{{ route('operations.activities.index') }}" class="link text-sm">&larr; Back to activities</a>
        <h1 class="mt-3 font-display text-3xl font-semibold tracking-tight text-slate-900 dark:text-white">Add activity</h1>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Allocate a budget and record what the committee agreed to spend.</p>
    </div>

    <x-ui.glass-card padding="p-6 sm:p-8" class="max-w-3xl">
        <form method="POST" action="{{ route('operations.activities.store') }}" class="space-y-5">
            @csrf
            @include('operations.activities._form')

            <div class="flex flex-wrap items-center gap-3 pt-1">
                <x-ui.button type="submit">Create activity</x-ui.button>
                <x-ui.button :href="route('operations.activities.index')" variant="ghost">Cancel</x-ui.button>
            </div>
        </form>
    </x-ui.glass-card>
</x-layouts.app>
