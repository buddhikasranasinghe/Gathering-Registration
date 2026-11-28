@php
    $activity = $activity ?? null;
    $selectedVendor = $activity?->vendor;
    $selectedVendorId = (string) old('vendor_id', $activity?->vendor_id !== null ? (string) $activity->vendor_id : 'new');
@endphp

<div class="sm:col-span-2 rounded-2xl border border-slate-200/70 p-4 dark:border-white/10">
    <p class="label">Vendor <span class="font-normal text-slate-500">(optional)</span></p>
    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Pick an existing vendor, or add a new one below.</p>

    <div class="mt-4">
        <label for="vendor_id" class="label">Existing vendor</label>
        <select id="vendor_id" name="vendor_id" class="field mt-1.5" data-vendor-picker>
            <option value="new" @selected($selectedVendorId === 'new')>Create a new vendor</option>
            @if ($vendors->isEmpty())
                <option value="" disabled @selected($selectedVendorId === '')>No vendors yet — add the details below</option>
            @else
                <option value="" @selected($selectedVendorId === '')>No vendor</option>
            @endif
            @foreach ($vendors as $existingVendor)
                <option
                    value="{{ $existingVendor->id }}"
                    @selected($selectedVendorId === (string) $existingVendor->id)
                    data-vendor-name="{{ $existingVendor->name }}"
                    data-vendor-contact-name="{{ $existingVendor->contact_name }}"
                    data-vendor-phone="{{ $existingVendor->phone }}"
                    data-vendor-notes="{{ $existingVendor->notes }}"
                >{{ $existingVendor->name }}</option>
            @endforeach
        </select>
        @error('vendor_id')
            <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
        @enderror
    </div>

    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label for="vendor_name" class="label">Vendor name</label>
            <input id="vendor_name" name="vendor[name]" type="text" value="{{ old('vendor.name', $selectedVendor?->name) }}" maxlength="255" placeholder="e.g. ABC Caterers" class="field mt-1.5" data-vendor-field="name">
            @error('vendor.name')
                <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="vendor_contact_name" class="label">Contact person</label>
            <input id="vendor_contact_name" name="vendor[contact_name]" type="text" value="{{ old('vendor.contact_name', $selectedVendor?->contact_name) }}" maxlength="255" class="field mt-1.5" data-vendor-field="contactName">
            @error('vendor.contact_name')
                <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="vendor_phone" class="label">Phone</label>
            <input id="vendor_phone" name="vendor[phone]" type="text" value="{{ old('vendor.phone', $selectedVendor?->phone) }}" maxlength="30" class="field mt-1.5" data-vendor-field="phone">
            @error('vendor.phone')
                <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>

        <div class="sm:col-span-2">
            <label for="vendor_notes" class="label">Vendor notes</label>
            <textarea id="vendor_notes" name="vendor[notes]" rows="2" maxlength="2000" class="field mt-1.5" data-vendor-field="notes">{{ old('vendor.notes', $selectedVendor?->notes) }}</textarea>
            @error('vendor.notes')
                <p class="mt-1.5 text-sm font-medium text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>
    </div>
</div>

<script>
    (() => {
        const picker = document.querySelector('[data-vendor-picker]');

        if (! picker) {
            return;
        }

        const fields = {
            name: document.querySelector('[data-vendor-field="name"]'),
            contactName: document.querySelector('[data-vendor-field="contactName"]'),
            phone: document.querySelector('[data-vendor-field="phone"]'),
            notes: document.querySelector('[data-vendor-field="notes"]'),
        };

        picker.addEventListener('change', () => {
            const vendor = picker.selectedOptions[0]?.dataset ?? {};

            Object.entries(fields).forEach(([key, field]) => {
                field.value = vendor['vendor' + key.charAt(0).toUpperCase() + key.slice(1)] ?? '';
            });
        });
    })();
</script>
