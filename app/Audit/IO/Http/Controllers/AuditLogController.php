<?php

declare(strict_types=1);

namespace App\Audit\IO\Http\Controllers;

use App\Audit\Entities\AuditLog;
use App\Audit\Presenters\AuditEntryPresenter;
use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use App\Operations\Entities\ActivityDocument;
use App\Operations\Entities\ActivityExpense;
use App\Participation\Entities\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function __construct(private readonly AuditEntryPresenter $presenter) {}

    public function __invoke(Request $request): View
    {
        $filters = [
            'causer' => $request->integer('causer') ?: null,
            'event' => $request->string('event')->toString() ?: null,
            'subject' => $request->string('subject')->toString() ?: null,
            'from' => $request->date('from'),
            'to' => $request->date('to'),
            'search' => $request->string('search')->toString() ?: null,
        ];

        $logs = AuditLog::query()
            ->with([
                'causer',
                'subject' => function (MorphTo $query): void {
                    $query->morphWith([
                        ActivityDocument::class => ['activity'],
                        ActivityExpense::class => ['activity'],
                        Payment::class => ['participant'],
                    ]);
                },
            ])
            ->when($filters['causer'], fn (Builder $query, int $causer) => $query->where('causer_id', $causer))
            ->when($filters['event'], fn (Builder $query, string $event) => $query->where('event', $event))
            ->when($filters['subject'], fn (Builder $query, string $subject) => $query->where('subject_type', $subject))
            ->when($filters['from'], fn (Builder $query, mixed $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'], fn (Builder $query, mixed $to) => $query->whereDate('created_at', '<=', $to))
            ->when($filters['search'], function (Builder $query, string $search): void {
                $term = '%'.$search.'%';

                $query->where(function (Builder $query) use ($term): void {
                    $query->where('description', 'like', $term)
                        ->orWhere('properties', 'like', $term)
                        ->orWhere('attribute_changes', 'like', $term);
                });
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $entries = $logs->getCollection()
            ->mapWithKeys(fn (AuditLog $log): array => [$log->id => $this->presenter->present($log)]);

        return view('audit.index', [
            'logs' => $logs,
            'entries' => $entries,
            'filters' => $filters,
            'users' => User::query()->orderBy('name')->get(),
            'subjectTypes' => AuditLog::query()
                ->whereNotNull('subject_type')
                ->select('subject_type')
                ->distinct()
                ->orderBy('subject_type')
                ->pluck('subject_type'),
            'events' => AuditLog::query()
                ->whereNotNull('event')
                ->select('event')
                ->distinct()
                ->orderBy('event')
                ->pluck('event'),
            'subjectLabels' => AuditLog::subjectLabels(),
        ]);
    }
}
