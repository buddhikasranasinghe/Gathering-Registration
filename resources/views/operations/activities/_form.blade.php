@php
    $activity = $activity ?? null;
    $scheduledAt = old('scheduled_at', $activity?->scheduled_at?->toDateString());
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

    <div>
        <label for="budget_amount" class="label">Allocated budget</label>
        <input id="budget_amount" name="budget_amount" type="number" step="0.01" min="0" value="{{ old('budget_amount', $activity?->budget_amount) }}" required class="field mt-1.5" placeholder="0.00">
        @error('budget_amount')
            <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
        @enderror
    </div>

    <div>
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
</div>
