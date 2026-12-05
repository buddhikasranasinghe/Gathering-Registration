@props([
    'action',
    'recipients',
    'activities' => null,
    'available' => 0.0,
    'idPrefix' => 'transfer',
    'recipientLabel' => 'Received by',
    'submitLabel' => 'Record handover',
    'emptyMessage' => 'There are no recipients available yet.',
    'activityFirst' => false,
])

@php
    $methods = \App\Participation\Entities\FundTransferMethod::cases();
    $selectedMethod = (string) old('method', 'cash');
    $showReceipt = $selectedMethod === \App\Participation\Entities\FundTransferMethod::BankTransfer->value;
@endphp

@if ($recipients->isEmpty())
    <p class="text-sm text-slate-600 dark:text-slate-400">{{ $emptyMessage }}</p>
@else
    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="grid gap-4 sm:grid-cols-2">
        @csrf

        @if ($activityFirst && $activities !== null)
            <div class="sm:col-span-2">
                <label for="{{ $idPrefix }}-activity" class="label">Activity</label>
                <select id="{{ $idPrefix }}-activity" name="activity_id" class="field mt-1.5" data-fund-transfer-activity>
                    <option value="">Not activity money</option>
                    @foreach ($activities as $activity)
                        <option value="{{ $activity->id }}" @selected((string) old('activity_id') === (string) $activity->id)>
                            {{ $activity->name }}
                        </option>
                    @endforeach
                </select>
                <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                    Choose an activity to pay its organisers, or leave it empty for a batch handover.
                </p>
                @error('activity_id')
                    <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <div>
            <label for="{{ $idPrefix }}-recipient" class="label">{{ $recipientLabel }}</label>
            <select id="{{ $idPrefix }}-recipient" name="to_user_id" class="field mt-1.5" data-fund-transfer-recipient required>
                <option value="">Choose a recipient</option>
                @foreach ($recipients as $recipient)
                    <option
                        value="{{ $recipient->id }}"
                        data-activity-ids="{{ $recipient->organisedActivities->pluck('id')->implode(',') }}"
                        @selected((string) old('to_user_id') === (string) $recipient->id)
                    >
                        {{ $recipient->name }} &mdash; {{ $recipient->displayRoleLabel() }}
                    </option>
                @endforeach
            </select>
            @if ($activityFirst)
                <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                    The list shows the organisers of the chosen activity, or batch treasurers when no activity is chosen.
                </p>
            @endif
            @error('to_user_id')
                <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>

        @if ($activities !== null && ! $activityFirst)
            <div>
                <label for="{{ $idPrefix }}-activity" class="label">Activity <span class="font-normal text-slate-400">(required for organisers)</span></label>
                <select id="{{ $idPrefix }}-activity" name="activity_id" class="field mt-1.5">
                    <option value="">Not activity money</option>
                    @foreach ($activities as $activity)
                        <option value="{{ $activity->id }}" @selected((string) old('activity_id') === (string) $activity->id)>
                            {{ $activity->name }}
                        </option>
                    @endforeach
                </select>
                @error('activity_id')
                    <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <div>
            <label for="{{ $idPrefix }}-amount" class="label">Amount</label>
            <input
                id="{{ $idPrefix }}-amount"
                name="amount"
                type="number"
                min="0.01"
                step="0.01"
                value="{{ old('amount') }}"
                class="field mt-1.5"
                placeholder="0.00"
                required
            >
            <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                Available: {{ number_format($available, 2) }}
            </p>
            @error('amount')
                <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="{{ $idPrefix }}-method" class="label">Method</label>
            <select id="{{ $idPrefix }}-method" name="method" data-fund-transfer-method class="field mt-1.5" required>
                @foreach ($methods as $method)
                    <option value="{{ $method->value }}" @selected(old('method', 'cash') === $method->value)>
                        {{ $method->label() }}
                    </option>
                @endforeach
            </select>
            @error('method')
                <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>

        <div data-fund-transfer-receipt @if (! $showReceipt) hidden @endif>
            <label for="{{ $idPrefix }}-receipt" class="label">Bank receipt <span class="font-normal text-slate-400">(optional)</span></label>
            <input
                id="{{ $idPrefix }}-receipt"
                name="receipt"
                type="file"
                accept="{{ \App\Participation\Entities\FundTransfer::RECEIPT_ACCEPT }}"
                data-file-summary="{{ $idPrefix }}-receipt-file-summary"
                data-max-bytes="5242880"
                class="field mt-1.5"
                @disabled(! $showReceipt)
            >
            <p id="{{ $idPrefix }}-receipt-file-summary" hidden class="mt-1.5 text-xs leading-relaxed text-slate-500 dark:text-slate-400" role="status" aria-live="polite"></p>
            <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                Attach the bank transfer receipt if you have one. JPG, PNG, HEIC, HEIF, or PDF up to 5 MB.
            </p>
            @error('receipt')
                <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="{{ $idPrefix }}-date" class="label">Date</label>
            <input
                id="{{ $idPrefix }}-date"
                name="handed_over_at"
                type="date"
                value="{{ old('handed_over_at', now()->toDateString()) }}"
                class="field mt-1.5"
                required
            >
            @error('handed_over_at')
                <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="{{ $idPrefix }}-reference" class="label">Reference <span class="font-normal text-slate-400">(optional)</span></label>
            <input
                id="{{ $idPrefix }}-reference"
                name="reference"
                type="text"
                maxlength="255"
                value="{{ old('reference') }}"
                class="field mt-1.5"
                placeholder="Bank reference or receipt number"
            >
            @error('reference')
                <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="{{ $idPrefix }}-note" class="label">Note <span class="font-normal text-slate-400">(optional)</span></label>
            <input
                id="{{ $idPrefix }}-note"
                name="note"
                type="text"
                maxlength="1000"
                value="{{ old('note') }}"
                class="field mt-1.5"
                placeholder="Any detail the recipient should know"
            >
            @error('note')
                <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-300">{{ $message }}</p>
            @enderror
        </div>

        <div class="sm:col-span-2">
            <x-ui.button type="submit">{{ $submitLabel }}</x-ui.button>
        </div>
    </form>
@endif
