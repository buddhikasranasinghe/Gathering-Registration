@props(['dismissible' => false])

@php($user = auth()->user())

<div class="flex h-full min-h-0 flex-col">
    <div class="flex items-center gap-2.5 border-b border-slate-300/50 px-5 py-5 dark:border-white/[0.06]">
        <a href="{{ route('home') }}" class="flex min-w-0 flex-1 items-center gap-2.5">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-tr from-purple-700 to-purple-500 font-display text-sm font-extrabold text-white shadow-lg shadow-purple-600/25">
                R
            </span>
            <span class="min-w-0">
                <span class="block truncate font-display text-sm font-bold leading-tight text-slate-900 dark:text-white">
                    {{ config('app.name') }}
                </span>
                <span class="mt-0.5 block text-[9px] font-mono uppercase tracking-[0.18em] text-slate-500 dark:text-slate-400">
                    Gathering
                </span>
            </span>
        </a>

        @if ($dismissible)
            <button
                type="button"
                data-sidebar-close
                aria-label="Close navigation"
                class="btn-icon-sm border border-slate-300/60 bg-white/60 text-slate-600 hover:bg-white hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-white"
            >
                <x-ui.icon name="close" />
            </button>
        @endif
    </div>

    <nav aria-label="Main navigation" class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
        <p class="sidebar-heading mb-2">Menu</p>

        @if ($user->activeDuty() === null)
            <x-ui.sidebar-link :href="route('home')" icon="home" :active="request()->routeIs('home')">
                Home
            </x-ui.sidebar-link>
        @endif

        @if ($user->activeCanManageParticipants())
            <x-ui.sidebar-link :href="route('participants.index')" icon="participants" :active="request()->routeIs('participants.*')">
                Participants
            </x-ui.sidebar-link>
        @endif

        @if ($user->activeCanViewAdmin())
            <x-ui.sidebar-link :href="route('batches.index')" icon="batches" :active="request()->routeIs('batches.*')">
                Batches
            </x-ui.sidebar-link>
        @endif

        @if ($user->activeCanViewTreasury())
            <x-ui.sidebar-link :href="route('treasury.index')" icon="treasury" :active="request()->routeIs('treasury.*')">
                Treasury
            </x-ui.sidebar-link>
        @endif

        @if ($user->activeCanViewReports())
            <x-ui.sidebar-link :href="route('reports.index')" icon="reports" :active="request()->routeIs('reports.*')">
                Reports
            </x-ui.sidebar-link>
        @endif

        @if ($user->activeCanAccessOperations())
            <x-ui.sidebar-link :href="route('operations.activities.index')" icon="operations" :active="request()->routeIs('operations.*')">
                Operations
            </x-ui.sidebar-link>
        @endif

        @if ($user->activeCanAccessAllocations())
            <x-ui.sidebar-link :href="route('allocations.types.index')" icon="allocations" :active="request()->routeIs('allocations.types.*')">
                Allocations
            </x-ui.sidebar-link>
        @endif

        @if ($user->activeCanViewIssuedTickets())
            <x-ui.sidebar-link :href="route('allocations.tickets.index')" icon="ticket" :active="request()->routeIs('allocations.tickets.*')">
                Issued tickets
            </x-ui.sidebar-link>
        @endif

        @if ($user->activeCanIssueAllocations())
            <x-ui.sidebar-link :href="route('allocations.counter.index')" icon="scan" :active="request()->routeIs('allocations.counter.*')">
                Counter
            </x-ui.sidebar-link>
        @endif

        @if ($user->activeCanViewAdmin())
            <x-ui.sidebar-link :href="route('users.index')" icon="users" :active="request()->routeIs('users.*')">
                Users
            </x-ui.sidebar-link>

            <x-ui.sidebar-link :href="route('audit.index')" icon="audit" :active="request()->routeIs('audit.*')">
                Audit log
            </x-ui.sidebar-link>
        @endif
    </nav>

    <div class="border-t border-slate-300/50 p-3 dark:border-white/[0.06]">
        <div class="flex items-center gap-2.5 rounded-xl px-1.5 py-1.5">
            <x-ui.avatar :name="$user->name" size="sm" />

            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold leading-tight text-slate-900 dark:text-white">
                    {{ $user->name }}
                </p>
                <x-ui.role-badge :role="$user->accountRole()" :label="$user->accountRole()->label()" size="sm" class="mt-1" />
            </div>

            <x-ui.theme-toggle />
        </div>

        <x-ui.duty-switcher :user="$user" />

        <form method="POST" action="{{ route('logout') }}" class="mt-1.5">
            @csrf
            <button type="submit" class="sidebar-link w-full text-left">
                <x-ui.icon name="logout" class="sidebar-link-icon" />
                <span class="flex-1 truncate">Log out</span>
            </button>
        </form>

        <p class="mt-3 px-1.5 text-[10px] font-mono uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">
            Ruhuna {{ now()->year }} &middot; v2.4
        </p>
    </div>
</div>
