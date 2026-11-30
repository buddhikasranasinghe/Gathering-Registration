@php
    $impersonation = app(\App\Identity\Services\ImpersonationManager::class);
    $impersonator = $impersonation->impersonator();
    $impersonated = auth()->user();
@endphp

@if ($impersonator !== null && $impersonated !== null)
    <div class="border-b border-amber-400/40 bg-amber-50/95 backdrop-blur-xl dark:border-amber-400/20 dark:bg-[#2a2110]/95">
        <div class="mx-auto flex w-full max-w-[1600px] flex-wrap items-center gap-3 px-4 py-3 sm:px-6 lg:px-8">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-amber-700 dark:bg-amber-400/15 dark:text-amber-200">
                <x-ui.icon name="impersonate" class="h-4 w-4" />
            </span>

            <p class="min-w-0 flex-1 text-sm leading-snug text-amber-900 dark:text-amber-100">
                You are impersonating <span class="font-semibold">{{ $impersonated->name }}</span>
                <span class="text-amber-700/80 dark:text-amber-200/80">({{ $impersonated->displayRoleLabel() }})</span>.
                Anything you do is recorded against their account.
            </p>

            <form method="POST" action="{{ route('impersonation.stop') }}" class="shrink-0">
                @csrf
                <x-ui.button type="submit" variant="primary" size="sm">Return to my account</x-ui.button>
            </form>
        </div>
    </div>
@endif
