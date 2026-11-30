<?php

declare(strict_types=1);

namespace App\Audit\Presenters;

use App\Audit\Entities\AuditLog;
use App\Identity\Entities\UserRole;
use App\Operations\Entities\Activity;
use App\Operations\Entities\ActivityDocument;
use App\Operations\Entities\ActivityExpense;
use App\Operations\Entities\ExpenseKind;
use App\Participation\Entities\AttendanceStatus;
use App\Participation\Entities\FundTransfer;
use App\Participation\Entities\FundTransferStatus;
use App\Participation\Entities\IssuedTicket;
use App\Participation\Entities\Payment;
use App\Participation\Entities\PaymentMethod;
use BackedEnum;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns a stored audit entry into a short sentence and the details that matter.
 *
 * The stored change data is never rewritten; presentation happens when the log
 * is read so older entries still render with the current field labels.
 */
final class AuditEntryPresenter
{
    /**
     * @return array{
     *     sentence: string,
     *     context: array<string, string>,
     *     changes: array<int, array{field: string, from: string, to: string}>
     * }
     */
    public function present(AuditLog $log): array
    {
        $old = $this->attributeChanges($log, 'old');
        $new = $this->attributeChanges($log, 'attributes');
        $fullChanges = $this->fullChanges($old, $new);
        $meaningfulChanges = $this->meaningfulChanges($fullChanges);
        $primaryField = $this->primaryChangeField($log, $meaningfulChanges);
        $featuredFields = $this->featuredFields($log, $primaryField);
        $values = $this->valuesFor($log, $old, $new);

        return [
            'sentence' => $this->sentence(
                $log,
                $values,
                $this->subjectName($log),
                $meaningfulChanges,
                $primaryField,
            ),
            'context' => $this->context($log, $values, $meaningfulChanges, $featuredFields),
            'changes' => $this->diffRows($fullChanges),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attributeChanges(AuditLog $log, string $key): array
    {
        return (array) ($log->attribute_changes?->get($key) ?? []);
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return array<string, mixed>
     */
    private function valuesFor(AuditLog $log, array $old, array $new): array
    {
        $stored = $log->event === 'deleted' ? $old : $new;
        $subject = $log->subject;
        $fields = [
            'name',
            'amount',
            'kind',
            'method',
            'paid_at',
            'note',
            'original_name',
            'ticket_number',
            'emailed_to',
            'role',
            'email',
            'phone',
            'contact_name',
            'scheduled_at',
            'budget_amount',
            'status',
            'from_user_name',
            'to_user_name',
            'handed_over_at',
            'reference',
        ];

        $values = [];

        foreach ($fields as $field) {
            $values[$field] = $stored[$field] ?? $subject?->{$field};
        }

        return $values;
    }

    /**
     * Every recorded field difference, including the internal bookkeeping fields.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function fullChanges(array $old, array $new): array
    {
        $fields = array_unique([...array_keys($old), ...array_keys($new)]);
        sort($fields);
        $changes = [];

        foreach ($fields as $field) {
            $from = $old[$field] ?? null;
            $to = $new[$field] ?? null;

            if ($from !== $to) {
                $changes[$field] = ['from' => $from, 'to' => $to];
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function meaningfulChanges(array $changes): array
    {
        return array_filter(
            $changes,
            fn (mixed $from, string $field): bool => ! $this->isInternal($field),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     * @return array<int, array{field: string, from: string, to: string}>
     */
    private function diffRows(array $changes): array
    {
        $rows = [];

        foreach ($changes as $field => $change) {
            $rows[] = [
                'field' => $this->fieldLabel($field),
                'from' => $this->format($field, $change['from']),
                'to' => $this->format($field, $change['to']),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    private function primaryChangeField(AuditLog $log, array $changes): ?string
    {
        if ($log->event !== 'updated') {
            return null;
        }

        if ($log->subject_type === FundTransfer::class) {
            foreach (['amount', 'status', 'method', 'handed_over_at', 'reference'] as $field) {
                if (isset($changes[$field])) {
                    return $field;
                }
            }
        }

        if ($log->subject_type === ActivityExpense::class || $log->subject_type === Payment::class) {
            foreach (['amount', 'paid_at', 'method', 'kind', 'note'] as $field) {
                if (isset($changes[$field])) {
                    return $field;
                }
            }
        }

        return array_key_first($changes);
    }

    /**
     * @return array<int, string>
     */
    private function featuredFields(AuditLog $log, ?string $primaryField): array
    {
        $fields = match ($log->subject_type) {
            ActivityExpense::class, Payment::class => ['amount', 'kind'],
            FundTransfer::class => ['amount', 'status'],
            ActivityDocument::class => ['original_name'],
            IssuedTicket::class => ['ticket_number', 'emailed_to'],
            default => ['name'],
        };

        if ($primaryField !== null && in_array($log->subject_type, [ActivityExpense::class, Payment::class], true)) {
            $fields[] = $primaryField;
        }

        return array_values(array_unique($fields));
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    private function sentence(
        AuditLog $log,
        array $values,
        string $subjectName,
        array $changes,
        ?string $primaryField,
    ): string {
        $event = (string) $log->event;
        $for = $subjectName !== '' ? ' for '.$subjectName : '';

        if ($log->subject_type === FundTransfer::class) {
            return $this->fundTransferSentence($log, $event, $values, $changes);
        }

        if ($log->subject_type === ActivityExpense::class || $log->subject_type === Payment::class) {
            return $this->paymentSentence($log, $event, $values, $changes, $primaryField, $for);
        }

        if ($log->subject_type === ActivityDocument::class) {
            $file = $this->value($values['original_name'] ?? null) ?: 'a file';

            return match ($event) {
                'created' => "Uploaded {$file} to {$subjectName}",
                'deleted' => "Removed {$file} from {$subjectName}",
                default => "Updated file {$file} in {$subjectName}",
            };
        }

        if ($log->subject_type === Activity::class && $event === 'assigned') {
            return $this->assignmentSentence($log, $subjectName);
        }

        if ($log->subject_type === IssuedTicket::class && $event === 'resent') {
            $ticket = $this->value($values['ticket_number'] ?? null) ?: 'ticket';
            $email = $this->value($values['emailed_to'] ?? null) ?: 'the participant';

            return "Re-sent ticket {$ticket} to {$email}";
        }

        $label = Str::lower($log->subjectLabel());
        $name = $subjectName !== '' ? ' '.$subjectName : '';

        return match ($event) {
            'created' => "Created {$label}{$name}",
            'deleted' => "Deleted {$label}{$name}",
            default => "Updated {$label}{$name}",
        };
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    private function fundTransferSentence(AuditLog $log, string $event, array $values, array $changes): string
    {
        $amount = $this->format('amount', $values['amount'] ?? null);
        $from = $this->value($values['from_user_name'] ?? null) ?: 'a sender';
        $to = $this->value($values['to_user_name'] ?? null) ?: 'a recipient';

        if ($event === 'created') {
            return "Recorded handover of {$amount} from {$from} to {$to}";
        }

        $toStatus = $this->value($changes['status']['to'] ?? null);

        return match ($toStatus) {
            FundTransferStatus::Confirmed->value => "Confirmed handover of {$amount} from {$from} to {$to}",
            FundTransferStatus::Rejected->value => "Rejected handover of {$amount} from {$from} to {$to}",
            FundTransferStatus::Cancelled->value => "Cancelled handover of {$amount} from {$from} to {$to}",
            default => "Updated handover of {$amount} from {$from} to {$to}",
        };
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    private function paymentSentence(
        AuditLog $log,
        string $event,
        array $values,
        array $changes,
        ?string $primaryField,
        string $for,
    ): string {
        $isExpense = $log->subject_type === ActivityExpense::class;
        $kind = $isExpense ? $this->format('kind', $values['kind'] ?? null) : '';
        $type = $kind !== '' && $kind !== '—' ? Str::lower($kind).' ' : '';
        $amount = $this->format('amount', $values['amount'] ?? null);

        return match ($event) {
            'created' => ($isExpense ? 'Recorded '.$this->article($kind).' '.$type : 'Recorded a ').'payment of '.$amount.$for,
            'deleted' => 'Deleted '.$amount.' '.$type.'payment'.$for,
            'updated' => $this->updatedPaymentSentence($changes, $primaryField, $type, $for),
            default => 'Updated '.$type.'payment'.$for,
        };
    }

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    private function updatedPaymentSentence(array $changes, ?string $field, string $type, string $for): string
    {
        if ($field !== null && isset($changes[$field])) {
            $from = $this->format($field, $changes[$field]['from']);
            $to = $this->format($field, $changes[$field]['to']);

            return 'Changed '.$type.'payment'.$for.': '.$this->fieldLabel($field).' '.$from.' → '.$to;
        }

        return 'Updated '.$type.'payment'.$for;
    }

    private function assignmentSentence(AuditLog $log, string $subjectName): string
    {
        $from = $this->organiserNames($log, 'from');
        $to = $this->organiserNames($log, 'to');
        $added = array_values(array_diff($to, $from));
        $removed = array_values(array_diff($from, $to));
        $parts = [];

        if ($added !== []) {
            $parts[] = 'added '.implode(', ', $added);
        }

        if ($removed !== []) {
            $parts[] = 'removed '.implode(', ', $removed);
        }

        return 'Changed organisers for '.$subjectName.($parts !== [] ? ': '.implode(', ', $parts) : '');
    }

    /**
     * @return array<int, string>
     */
    private function organiserNames(AuditLog $log, string $direction): array
    {
        $names = $log->getProperty('organisers_'.$direction.'_names');
        $ids = $log->getProperty('organisers_'.$direction);

        if (is_array($names) && $names !== []) {
            return array_values(array_map('strval', $names));
        }

        if (is_array($ids)) {
            return array_map(fn (mixed $id): string => 'User #'.$id, $ids);
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     * @param  array<int, string>  $featuredFields
     * @return array<string, string>
     */
    private function context(AuditLog $log, array $values, array $changes, array $featuredFields): array
    {
        $contextFields = $this->contextFields($log);
        $context = [];

        foreach ($contextFields as $field) {
            if (in_array($field, $featuredFields, true) || $this->format($field, $values[$field] ?? null) === '—') {
                continue;
            }

            $context[$this->fieldLabel($field)] = $this->changeText($log, $field, $changes, $values[$field] ?? null);
        }

        if ($log->event === 'updated') {
            foreach ($changes as $field => $change) {
                if (in_array($field, $contextFields, true) || in_array($field, $featuredFields, true)) {
                    continue;
                }

                $context[$this->fieldLabel($field)] = $this->format($field, $change['from']).' → '.$this->format($field, $change['to']);
            }
        }

        $context = array_slice($context, 0, 4, true);

        $impersonatedBy = $log->getProperty('impersonated_by_name');

        if (is_string($impersonatedBy) && $impersonatedBy !== '') {
            $context['Impersonated by'] = $impersonatedBy;
        }

        return $context;
    }

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    private function changeText(AuditLog $log, string $field, array $changes, mixed $current): string
    {
        if ($log->event === 'updated' && isset($changes[$field])) {
            return $this->format($field, $changes[$field]['from']).' → '.$this->format($field, $changes[$field]['to']);
        }

        return $this->format($field, $current);
    }

    /**
     * @return array<int, string>
     */
    private function contextFields(AuditLog $log): array
    {
        return match ($log->subject_type) {
            ActivityExpense::class => ['paid_at', 'method', 'note'],
            FundTransfer::class => ['from_user_name', 'to_user_name', 'method', 'handed_over_at', 'reference', 'note'],
            Payment::class => ['paid_at', 'method'],
            Activity::class => ['scheduled_at', 'budget_amount'],
            IssuedTicket::class => ['status', 'emailed_to'],
            default => [],
        };
    }

    private function isInternal(string $field): bool
    {
        return $field === 'id'
            || str_ends_with($field, '_id')
            || in_array($field, [
                'created_at',
                'updated_at',
                'deleted_at',
                'archived_at',
                'updated_by',
                'updated_by_name',
                'recorded_by',
                'recorded_by_name',
                'issued_by',
                'issued_by_name',
                'deactivated_by',
                'deactivated_by_name',
                'archived_by',
                'import_key',
                'last_imported_at',
                'path',
                'disk',
                'file_disk',
                'slip_path',
                'file_path',
            ], true);
    }

    private function subjectName(AuditLog $log): string
    {
        $stored = $log->getProperty('subject_name');

        if (is_string($stored) && $stored !== '') {
            return $stored;
        }

        $subject = $log->subject;
        $relatedName = match ($log->subject_type) {
            ActivityExpense::class, ActivityDocument::class => $subject?->activity?->name,
            Payment::class => $subject?->participant?->name,
            default => null,
        };

        if (is_string($relatedName) && $relatedName !== '') {
            return $relatedName;
        }

        foreach (['name', 'original_name', 'ticket_number'] as $attribute) {
            $name = $subject?->{$attribute};

            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return $log->subjectLabel().($log->subject_id ? ' #'.$log->subject_id : '');
    }

    private function fieldLabel(string $field): string
    {
        return [
            'kind' => 'Type',
            'paid_at' => 'Date',
            'paid_amount' => 'Amount',
            'scheduled_at' => 'Date',
            'budget_amount' => 'Budget',
            'agreed_amount' => 'Agreed amount',
            'original_name' => 'File',
            'ticket_number' => 'Ticket',
            'emailed_to' => 'Sent to',
            'from_user_name' => 'From',
            'to_user_name' => 'To',
            'handed_over_at' => 'Handed over on',
            'reference' => 'Reference',
            'note' => 'Note',
            'attending' => 'Attending',
            'attendance_status' => 'Attendance',
        ][$field] ?? Str::headline($field);
    }

    private function format(string $field, mixed $value): string
    {
        $value = $this->value($value);

        if ($value === '') {
            return '—';
        }

        if (in_array($field, ['amount', 'budget_amount', 'agreed_amount', 'ticket_price'], true)) {
            return 'Rs. '.number_format((float) $value, 2);
        }

        if (in_array($field, ['paid_at', 'scheduled_at', 'handed_over_at', 'emailed_at', 'emailed_to_date'], true)) {
            return $this->date($value);
        }

        return match ($field) {
            'method' => PaymentMethod::tryFrom($value)?->label() ?? Str::headline($value),
            'kind' => ExpenseKind::tryFrom($value)?->label() ?? Str::headline($value),
            'role' => UserRole::tryFrom($value)?->label() ?? Str::headline($value),
            'status' => Str::headline($value),
            'attending' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'Yes' : 'No',
            'attendance_status' => AttendanceStatus::tryFrom($value)?->label() ?? Str::headline($value),
            default => $value,
        };
    }

    private function date(string $value): string
    {
        try {
            return Carbon::parse($value)->format('d M Y');
        } catch (Throwable) {
            return $value;
        }
    }

    private function value(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            return json_encode($value) ?: '';
        }

        return (string) $value;
    }

    private function article(string $word): string
    {
        return Str::startsWith(Str::lower($word), ['a', 'e', 'i', 'o', 'u']) ? 'an' : 'a';
    }
}
