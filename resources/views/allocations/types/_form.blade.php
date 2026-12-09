@php
    $allocationType = $allocationType ?? null;
@endphp

<div>
    <label for="name" class="label">Name</label>
    <input id="name" name="name" type="text" value="{{ old('name', $allocationType?->name) }}" required maxlength="255" placeholder="e.g. Morning Snack" class="field mt-1.5">
    @error('name')
        <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="per_attendee_quantity" class="label">Per attendee</label>
    <input id="per_attendee_quantity" name="per_attendee_quantity" type="number" min="1" max="65535" value="{{ old('per_attendee_quantity', $allocationType?->per_attendee_quantity ?? 1) }}" required class="field mt-1.5">
    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">How many units each attending person is entitled to.</p>
    @error('per_attendee_quantity')
        <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
    @enderror
</div>
