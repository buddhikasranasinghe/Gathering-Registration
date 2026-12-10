<x-layouts.app title="Home">
    <section class="glass relative mb-6 overflow-hidden p-6 sm:p-8">
        <span aria-hidden="true" class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-gradient-to-br from-fuchsia-400/40 to-purple-400/40 blur-3xl"></span>
        <span aria-hidden="true" class="pointer-events-none absolute -bottom-24 left-10 h-56 w-56 rounded-full bg-gradient-to-br from-violet-400/30 to-indigo-300/30 blur-3xl"></span>

        <div class="relative">
            <p class="text-[0.65rem] font-semibold uppercase tracking-[0.24em] text-violet-700 dark:text-violet-300">Countdown</p>

            @if ($countdown->hasPassed())
                <p class="mt-2 font-display text-2xl font-semibold text-slate-900 dark:text-white">The function has passed.</p>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Thank you for being part of the gathering.</p>
            @elseif ($countdown->isToday())
                <p class="mt-2 font-display text-2xl font-semibold text-slate-900 dark:text-white">The function is today.</p>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">See you on the dance floor.</p>
            @else
                <p class="mt-2 flex flex-wrap items-baseline gap-3">
                    <span class="animate-pulse-glow font-display text-5xl font-bold tabular-nums text-gradient sm:text-6xl">{{ $countdown->remainingDays() }}</span>
                    <span class="text-sm font-semibold uppercase tracking-[0.2em] text-slate-600 dark:text-slate-300">
                        {{ $countdown->remainingDays() === 1 ? 'day to go' : 'days to go' }}
                    </span>
                </p>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">The countdown is on. Get your people together.</p>
            @endif
        </div>
    </section>

    @php
        $user = auth()->user();
        $duties = $user->availableDuties();
        $activeDuty = $user->activeDuty();
    @endphp

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="glass animate-rise p-6 sm:p-8 lg:col-span-2">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex items-center gap-4">
                    <x-ui.avatar :name="$user->name" size="lg" />

                    <div>
                        <h1 class="font-display text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">
                            Welcome, {{ $user->name }}
                        </h1>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                            @if ($activeDuty === null)
                                You are in the default view.
                            @else
                                You are acting as {{ $user->dutyLabel($activeDuty) }}.
                            @endif
                        </p>
                    </div>
                </div>

                <x-ui.role-badge :role="$user->accountRole()" :label="$user->accountRole()->label()" />
            </div>

            <dl class="mt-8 grid gap-4 sm:grid-cols-2">
                <div class="glass-soft p-4">
                    <dt class="label">Email</dt>
                    <dd class="mt-1.5 break-all text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $user->email }}</dd>
                </div>

                <div class="glass-soft p-4">
                    <dt class="label">Account role</dt>
                    <dd class="mt-1.5 text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $user->accountRole()->label() }}</dd>
                </div>
            </dl>
        </section>

        <div class="flex flex-col gap-6">
            @if ($duties !== [])
                <section class="glass animate-rise p-6">
                    <p class="label">Your duties</p>

                    <div class="mt-4 flex flex-col gap-2.5">
                        @foreach ($duties as $duty)
                            @php($isActive = $activeDuty === $duty)

                            <form method="POST" action="{{ route('duty.switch') }}">
                                @csrf
                                <input type="hidden" name="duty" value="{{ $duty->value }}">

                                <button
                                    type="submit"
                                    @class([
                                        'glass-soft flex w-full items-center justify-between gap-3 px-4 py-3 text-left text-sm font-semibold transition hover:text-violet-700 dark:hover:text-violet-200',
                                        'text-violet-800 ring-1 ring-violet-500/40 dark:text-violet-100' => $isActive,
                                        'text-slate-800 dark:text-slate-200' => ! $isActive,
                                    ])
                                >
                                    <span class="min-w-0 truncate">
                                        {{ $isActive ? 'Acting as ' : '' }}{{ $user->dutyLabel($duty) }}
                                    </span>
                                    <span aria-hidden="true">{{ $isActive ? '✓' : '→' }}</span>
                                </button>
                            </form>
                        @endforeach

                        @if ($activeDuty !== null)
                            <form method="POST" action="{{ route('duty.switch') }}">
                                @csrf
                                <input type="hidden" name="duty" value="{{ \App\Identity\Entities\Duty::DEFAULT_VALUE }}">

                                <button type="submit" class="link px-1 text-left text-xs font-semibold">
                                    Return to default view
                                </button>
                            </form>
                        @endif
                    </div>
                </section>
            @endif

            <section class="glass animate-rise p-6">
                <p class="label">Quick links</p>

                <div class="mt-4 flex flex-col gap-2.5">
                    @if ($user->activeCanManageParticipants())
                        <a href="{{ route('participants.index') }}" class="glass-soft flex items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-800 transition hover:text-violet-700 dark:text-slate-200 dark:hover:text-violet-200">
                            <span>Participants</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @endif

                    @if ($user->activeCanViewTreasury())
                        <a href="{{ route('treasury.index') }}" class="glass-soft flex items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-800 transition hover:text-violet-700 dark:text-slate-200 dark:hover:text-violet-200">
                            <span>Treasury</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @endif

                    @if ($user->activeCanAccessOperations())
                        <a href="{{ route('operations.activities.index') }}" class="glass-soft flex items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-800 transition hover:text-violet-700 dark:text-slate-200 dark:hover:text-violet-200">
                            <span>Operations</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @endif

                    @if ($user->activeCanAccessAllocations())
                        <a href="{{ route('allocations.types.index') }}" class="glass-soft flex items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-800 transition hover:text-violet-700 dark:text-slate-200 dark:hover:text-violet-200">
                            <span>Allocations</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @endif

                    @if ($user->activeCanViewIssuedTickets())
                        <a href="{{ route('allocations.tickets.index') }}" class="glass-soft flex items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-800 transition hover:text-violet-700 dark:text-slate-200 dark:hover:text-violet-200">
                            <span>Issued tickets</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @endif

                    @if ($user->activeCanIssueAllocations())
                        <a href="{{ route('allocations.counter.index') }}" class="glass-soft flex items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-800 transition hover:text-violet-700 dark:text-slate-200 dark:hover:text-violet-200">
                            <span>Counter</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @endif

                    @if ($user->activeCanViewAdmin())
                        <a href="{{ route('users.index') }}" class="glass-soft flex items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-800 transition hover:text-violet-700 dark:text-slate-200 dark:hover:text-violet-200">
                            <span>Users</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                        <a href="{{ route('batches.index') }}" class="glass-soft flex items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-800 transition hover:text-violet-700 dark:text-slate-200 dark:hover:text-violet-200">
                            <span>Batches</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @endif
                </div>

                <p class="mt-6 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                    One gathering, one guest list. Keep the roster tidy and the memories loud.
                </p>
            </section>
        </div>
    </div>
</x-layouts.app>
