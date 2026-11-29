<x-layouts.app title="Edit activity">
    <div class="mb-6">
        <a href="{{ route('operations.activities.show', $activity) }}" class="link text-sm">&larr; Back to activity</a>
        <h1 class="mt-3 font-display text-3xl font-semibold tracking-tight text-slate-900 dark:text-white">Edit activity</h1>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Update the budget, agreed amount, vendor or schedule.</p>
    </div>

    <x-ui.glass-card padding="p-6 sm:p-8" class="max-w-3xl">
        <form method="POST" action="{{ route('operations.activities.update', $activity) }}" class="space-y-5">
            @csrf
            @method('PATCH')
            @include('operations.activities._form', ['activity' => $activity])

            <div class="flex flex-wrap items-center gap-3 pt-1">
                <x-ui.button type="submit">Save changes</x-ui.button>
                <x-ui.button :href="route('operations.activities.show', $activity)" variant="ghost">Cancel</x-ui.button>
            </div>
        </form>
    </x-ui.glass-card>
</x-layouts.app>
