<x-layouts.app title="Users">
    @php($impersonating = app(\App\Identity\Services\ImpersonationManager::class)->isActive())

    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-[0.65rem] font-semibold uppercase tracking-[0.24em] text-violet-700 dark:text-violet-300">Access</p>
            <h1 class="mt-1 font-display text-3xl font-semibold tracking-tight text-slate-900 dark:text-white">Users</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                Manage account roles and duties. You cannot change your own role.
            </p>
        </div>

        <x-ui.button type="button" data-slide-over-open="user-create-form">Add user</x-ui.button>
    </div>


    <section class="glass overflow-hidden">
        <form
            id="filters-form"
            method="GET"
            action="{{ route('users.index') }}"
            data-auto-filter
            class="flex flex-wrap items-end gap-3 border-b border-slate-300/40 p-4 dark:border-white/10 sm:p-5"
        >
            <div class="min-w-48 flex-1">
                <label for="search" class="label">Search</label>
                <input
                    id="search"
                    name="search"
                    type="search"
                    value="{{ $filters['search'] }}"
                    placeholder="Name or email"
                    class="field mt-1.5"
                >
            </div>

            <div>
                <label for="role" class="label">Role</label>
                <select id="role" name="role" class="field mt-1.5">
                    <option value="">All roles</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->value }}" @selected($filters['role']?->value === $role->value)>
                            {{ $role->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="batch" class="label">Batch</label>
                <select id="batch" name="batch_id" class="field mt-1.5">
                    <option value="">All batches</option>
                    @foreach ($batches as $batch)
                        <option value="{{ $batch->id }}" @selected($filters['batchId'] === $batch->id)>{{ $batch->name }}</option>
                    @endforeach
                </select>
            </div>

            <a href="{{ route('users.index') }}" class="link pb-2.5 text-sm">Reset</a>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-300/40 text-left text-sm dark:divide-white/10">
                <thead class="table-head">
                    <tr>
                        <th scope="col" class="px-4 py-3">User</th>
                        <th scope="col" class="px-4 py-3">Role</th>
                        <th scope="col" class="hidden px-4 py-3 sm:table-cell">Batch</th>
                        <th scope="col" class="hidden px-4 py-3 md:table-cell">Joined</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-300/30 dark:divide-white/5">
                    @forelse ($users as $user)
                        <tr class="table-row">
                            <td class="px-4 py-3 align-top">
                                <div class="flex items-start gap-3">
                                    <x-ui.avatar :name="$user->name" size="sm" class="mt-0.5" />

                                    <div>
                                        <p class="font-display text-[0.95rem] font-semibold text-slate-900 dark:text-white">{{ $user->name }}</p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $user->email }}</p>
                                    </div>
                                </div>
                            </td>

                            <td class="px-4 py-3 align-top">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-ui.role-badge :role="$user->accountRole()" :label="$user->accountRole()->label()" :size="'sm'" />

                                    @foreach ($user->availableDuties() as $duty)
                                        <x-ui.role-badge :role="$duty->role()" :label="$user->dutyLabel($duty)" :size="'sm'" />
                                    @endforeach
                                </div>
                            </td>

                            <td class="hidden px-4 py-3 align-top sm:table-cell">
                                @if ($user->batch)
                                    <x-ui.badge tone="violet">{{ $user->batch->name }}</x-ui.badge>
                                @else
                                    <span class="text-slate-400 dark:text-slate-500">&mdash;</span>
                                @endif
                            </td>

                            <td class="hidden px-4 py-3 align-top text-slate-600 dark:text-slate-300 md:table-cell">
                                {{ $user->created_at->format('j M Y') }}
                            </td>

                            <td class="px-4 py-3 align-top text-right">
                                @if (auth()->id() === $user->id)
                                    <span
                                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 dark:text-slate-400"
                                        title="You cannot change your own role."
                                    >
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <rect width="18" height="11" x="3" y="11" rx="2" />
                                            <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                                        </svg>
                                        Protected
                                    </span>
                                @else
                                    <div class="inline-flex items-start justify-end gap-2">
                                        <form method="POST" action="{{ route('users.role.update', $user) }}">
                                            @csrf
                                            @method('PATCH')

                                            <details class="group relative" data-role-picker>
                                                <summary class="btn btn-secondary btn-sm cursor-pointer select-none list-none [&::-webkit-details-marker]:hidden">
                                                    Edit roles
                                                </summary>

                                                <div class="absolute right-0 z-20 mt-2 w-64 space-y-4 rounded-2xl border border-slate-300/60 bg-white/95 p-4 text-left shadow-xl shadow-slate-900/10 backdrop-blur-xl dark:border-white/10 dark:bg-[#19162b]/95">
                                                    <fieldset>
                                                        <legend class="label">Account role</legend>

                                                        <div class="mt-2 space-y-1.5">
                                                            <label class="flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-200">
                                                                <input
                                                                    type="radio"
                                                                    name="permission"
                                                                    value="{{ \App\Identity\Entities\UserRole::User->value }}"
                                                                    @checked(! $user->isSuperAdmin())
                                                                >
                                                                User
                                                            </label>

                                                            <label class="flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-200">
                                                                <input
                                                                    type="radio"
                                                                    name="permission"
                                                                    value="{{ \App\Identity\Entities\UserRole::SuperAdmin->value }}"
                                                                    @checked($user->isSuperAdmin())
                                                                >
                                                                Super Admin
                                                            </label>
                                                        </div>
                                                    </fieldset>

                                                    <fieldset>
                                                        <legend class="label">Duties</legend>

                                                        <div class="mt-2 space-y-1.5">
                                                            <label class="flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-200">
                                                                <input
                                                                    type="checkbox"
                                                                    name="treasurer_roles[]"
                                                                    value="{{ \App\Identity\Entities\UserRole::MainTreasurer->value }}"
                                                                    @checked($user->hasRoleValue(\App\Identity\Entities\UserRole::MainTreasurer))
                                                                >
                                                                Main Treasurer
                                                            </label>

                                                            <label class="flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-200">
                                                                <input
                                                                    type="checkbox"
                                                                    name="treasurer_roles[]"
                                                                    value="{{ \App\Identity\Entities\UserRole::Admin->value }}"
                                                                    @checked($user->hasRoleValue(\App\Identity\Entities\UserRole::Admin))
                                                                    @disabled($user->batch === null)
                                                                >
                                                                Treasurer{{ $user->batch ? ' — '.$user->batch->name : '' }}
                                                            </label>

                                                            <label class="flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-200">
                                                                <input
                                                                    type="checkbox"
                                                                    name="treasurer_roles[]"
                                                                    value="{{ \App\Identity\Entities\UserRole::Counter->value }}"
                                                                    @checked($user->hasRoleValue(\App\Identity\Entities\UserRole::Counter))
                                                                >
                                                                Counter
                                                            </label>
                                                        </div>

                                                        @if ($user->batch === null)
                                                            <p class="mt-2 text-[11px] leading-snug text-slate-500 dark:text-slate-400">
                                                                Treasurer needs a batch.
                                                            </p>
                                                        @endif

                                                        <p class="mt-2 text-[11px] leading-snug text-slate-500 dark:text-slate-400">
                                                            A Super Admin can also hold duties.
                                                        </p>
                                                    </fieldset>

                                                    <button type="submit" class="btn btn-primary btn-sm w-full">Save roles</button>
                                                </div>
                                            </details>
                                        </form>

                                        @if (! $impersonating && ! $user->isSuperAdmin())
                                            <form method="POST" action="{{ route('users.impersonate', $user) }}">
                                                @csrf
                                                <button
                                                    type="submit"
                                                    class="btn-icon-sm border border-slate-300/60 bg-white/60 text-slate-600 hover:bg-white hover:text-violet-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500 dark:border-white/10 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-violet-200"
                                                    title="Impersonate {{ $user->name }}"
                                                    aria-label="Impersonate {{ $user->name }}"
                                                >
                                                    <x-ui.icon name="impersonate" />
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-14 text-center">
                                <p class="font-display text-base font-semibold text-slate-700 dark:text-slate-200">No users found</p>
                                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">No users match the current search.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($users->hasPages())
            <div class="border-t border-slate-300/40 p-4 dark:border-white/10">
                {{ $users->links() }}
            </div>
        @endif
    </section>

    <x-ui.slide-over
        id="user-create-form"
        title="Add user"
        description="Create an account and assign its roles. The user signs in with an email code."
        :auto-open="$errors->any() && old('_form') === 'create-user'"
    >
        <form id="user-create-form-fields" method="POST" action="{{ route('users.store') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="_form" value="create-user">

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="create-user-name" class="label">Name</label>
                    <input id="create-user-name" name="name" type="text" value="{{ old('name') }}" required maxlength="255" class="field mt-1.5">
                    @error('name')
                        <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="create-user-nickname" class="label">Nickname <span class="font-normal text-slate-500 dark:text-slate-400">(optional)</span></label>
                    <input id="create-user-nickname" name="nickname" type="text" value="{{ old('nickname') }}" maxlength="255" class="field mt-1.5">
                    @error('nickname')
                        <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="create-user-email" class="label">Email</label>
                <input id="create-user-email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" class="field mt-1.5">
                @error('email')
                    <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="create-user-batch" class="label">Batch</label>
                <select id="create-user-batch" name="batch_id" class="field mt-1.5">
                    <option value="">No batch</option>
                    @foreach ($batches as $batch)
                        <option value="{{ $batch->id }}" @selected((string) old('batch_id') === (string) $batch->id)>{{ $batch->name }}</option>
                    @endforeach
                </select>
                @error('batch_id')
                    <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                @enderror
            </div>

            <fieldset>
                <legend class="label">Account role</legend>

                <div class="mt-2 space-y-1.5">
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700 dark:text-slate-200">
                        <input
                            type="radio"
                            name="permission"
                            value="{{ \App\Identity\Entities\UserRole::User->value }}"
                            @checked(old('permission', \App\Identity\Entities\UserRole::User->value) === \App\Identity\Entities\UserRole::User->value)
                        >
                        User
                    </label>

                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700 dark:text-slate-200">
                        <input
                            type="radio"
                            name="permission"
                            value="{{ \App\Identity\Entities\UserRole::SuperAdmin->value }}"
                            @checked(old('permission') === \App\Identity\Entities\UserRole::SuperAdmin->value)
                        >
                        Super Admin
                    </label>
                </div>

                @error('permission')
                    <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                @enderror
            </fieldset>

            <fieldset>
                <legend class="label">Duties</legend>

                <div class="mt-2 space-y-1.5">
                    @foreach ([\App\Identity\Entities\UserRole::MainTreasurer, \App\Identity\Entities\UserRole::Admin, \App\Identity\Entities\UserRole::Counter] as $role)
                        <label class="flex items-center gap-2 text-sm font-medium text-slate-700 dark:text-slate-200">
                            <input
                                type="checkbox"
                                name="treasurer_roles[]"
                                value="{{ $role->value }}"
                                @checked(in_array($role->value, (array) old('treasurer_roles', []), true))
                            >
                            {{ $role->label() }}
                        </label>
                    @endforeach
                </div>

                <p class="mt-2 text-[11px] leading-snug text-slate-500 dark:text-slate-400">
                    Treasurer needs a batch. A Super Admin can also hold duties.
                </p>

                @error('treasurer_roles')
                    <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                @enderror

                @error('treasurer_roles.*')
                    <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
                @enderror
            </fieldset>
        </form>

        <x-slot:footer>
            <div class="flex flex-wrap items-center justify-end gap-3">
                <x-ui.button type="button" variant="ghost" data-slide-over-close>Cancel</x-ui.button>
                <x-ui.button type="submit" form="user-create-form-fields">Create user</x-ui.button>
            </div>
        </x-slot:footer>
    </x-ui.slide-over>
</x-layouts.app>
