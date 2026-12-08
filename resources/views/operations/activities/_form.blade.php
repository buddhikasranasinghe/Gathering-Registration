@php
    $activity = $activity ?? null;
    $scheduledAt = old('scheduled_at', $activity?->scheduled_at?->toDateString());
    $selectedOrganiserIds = old('organiser_ids_present')
        ? (array) old('organiser_ids', [])
        : ($activity !== null ? $activity->organisers->pluck('id')->all() : []);
@endphp

<div class="grid gap-5 sm:grid-cols-2">
    <div class="sm:col-span-2">
        <label for="name" class="label">Activity name</label>
        <input id="name" name="name" type="text" value="{{ old('name', $activity?->name) }}" required maxlength="255" placeholder="e.g. Morning snack" class="field mt-1.5">
        @error('name')
            <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
        @enderror
    </div>

    <div class="sm:col-span-2">
        <label for="scheduled_at" class="label">Scheduled for</label>
        <input id="scheduled_at" name="scheduled_at" type="date" value="{{ $scheduledAt }}" class="field mt-1.5">
        @error('scheduled_at')
            <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
        @enderror
    </div>

    <div class="sm:col-span-2">
        <label for="budget_amount" class="label">Allocated budget</label>
        <input id="budget_amount" name="budget_amount" type="number" step="0.01" min="0" value="{{ old('budget_amount', $activity?->budget_amount) }}" required class="field mt-1.5" placeholder="0.00">
        @error('budget_amount')
            <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
        @enderror
    </div>

    <div class="sm:col-span-2">
        <label for="agreed_amount" class="label">Agreed vendor amount <span class="font-normal text-slate-500">(optional)</span></label>
        <input id="agreed_amount" name="agreed_amount" type="number" step="0.01" min="0" value="{{ old('agreed_amount', $activity?->agreed_amount) }}" class="field mt-1.5" placeholder="0.00">
        @error('agreed_amount')
            <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
        @enderror
    </div>

    @include('operations.activities._vendor-fields')

    <div class="sm:col-span-2">
        <label for="notes" class="label">Notes <span class="font-normal text-slate-500">(optional)</span></label>
        <textarea id="notes" name="notes" rows="3" maxlength="2000" class="field mt-1.5">{{ old('notes', $activity?->notes) }}</textarea>
        @error('notes')
            <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
        @enderror
    </div>

    @isset($users)
        <div class="sm:col-span-2">
            <p class="label">Organisers <span class="font-normal text-slate-500">(optional)</span></p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">People who can log payments for this activity.</p>

            <input type="hidden" name="organiser_ids_present" value="1">

            <div class="mt-2 max-h-56 space-y-2 overflow-y-auto rounded-2xl border border-slate-200/70 p-4 dark:border-white/10">
                @foreach ($users as $user)
                    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <input
                            type="checkbox"
                            name="organiser_ids[]"
                            value="{{ $user->id }}"
                            @checked(in_array($user->id, $selectedOrganiserIds))
                            class="h-4 w-4 rounded border-slate-300 text-violet-600 focus:ring-violet-500 dark:border-white/20 dark:bg-white/10"
                        >
                        <span>{{ $user->displayName() }}</span>
                        @if ($user->batch)
                            <x-ui.badge tone="violet" size="sm">{{ $user->batch->name }}</x-ui.badge>
                        @endif
                    </label>
                @endforeach
            </div>

            @error('organiser_ids')
                <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
            @error('organiser_ids.*')
                <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>
    @endisset
</div>
