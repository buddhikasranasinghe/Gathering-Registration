<x-layouts.app title="Add allocation type">
    <div class="mb-6">
        <a href="{{ route('allocations.types.index') }}" class="link text-sm">&larr; Back to allocation types</a>
        <h1 class="mt-3 font-display text-3xl font-semibold tracking-tight text-slate-900 dark:text-white">Add allocation type</h1>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
            Every attending person on a ticket receives the per-attendee quantity.
        </p>
    </div>

    <x-ui.glass-card padding="p-6 sm:p-8" class="max-w-2xl">
        <form method="POST" action="{{ route('allocations.types.store') }}" class="space-y-5">
            @csrf

            @include('allocations.types._form')

            <div class="flex flex-wrap items-center gap-3 pt-1">
                <x-ui.button type="submit">Create allocation type</x-ui.button>
                <x-ui.button :href="route('allocations.types.index')" variant="ghost">Cancel</x-ui.button>
            </div>
        </form>
    </x-ui.glass-card>
</x-layouts.app>
