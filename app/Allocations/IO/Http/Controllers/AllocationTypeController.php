<?php

declare(strict_types=1);

namespace App\Allocations\IO\Http\Controllers;

use App\Allocations\Entities\AllocationType;
use App\Allocations\IO\Http\Requests\StoreAllocationTypeRequest;
use App\Allocations\IO\Http\Requests\UpdateAllocationTypeRequest;
use App\Allocations\Services\AllocationOverviewQuery;
use App\Allocations\UseCases\CreateAllocationTypeUseCase;
use App\Allocations\UseCases\Requests\CreateAllocationTypeRequest as CreateAllocationType;
use App\Allocations\UseCases\Requests\UpdateAllocationTypeRequest as UpdateAllocationType;
use App\Allocations\UseCases\ToggleAllocationTypeUseCase;
use App\Allocations\UseCases\UpdateAllocationTypeUseCase;
use App\Foundation\IO\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AllocationTypeController extends Controller
{
    public function index(AllocationOverviewQuery $overview): View
    {
        return view('allocations.types.index', [
            'allocationTypes' => AllocationType::query()
                ->orderBy('name')
                ->orderBy('id')
                ->get(),
            'breakdown' => $overview->batchBreakdown(),
        ]);
    }

    public function create(): View
    {
        return view('allocations.types.create');
    }

    public function store(
        StoreAllocationTypeRequest $request,
        CreateAllocationTypeUseCase $createAllocationType,
    ): RedirectResponse {
        $allocationType = $createAllocationType->handle(new CreateAllocationType(
            name: $request->string('name')->toString(),
            perAttendeeQuantity: $request->integer('per_attendee_quantity'),
        ));

        return redirect()
            ->route('allocations.types.index')
            ->with('status', $allocationType->name.' was created.');
    }

    public function edit(AllocationType $allocationType): View
    {
        return view('allocations.types.edit', ['allocationType' => $allocationType]);
    }

    public function update(
        UpdateAllocationTypeRequest $request,
        AllocationType $allocationType,
        UpdateAllocationTypeUseCase $updateAllocationType,
    ): RedirectResponse {
        $allocationType = $updateAllocationType->handle(new UpdateAllocationType(
            allocationType: $allocationType,
            name: $request->string('name')->toString(),
            perAttendeeQuantity: $request->integer('per_attendee_quantity'),
        ));

        return redirect()
            ->route('allocations.types.index')
            ->with('status', $allocationType->name.' was updated.');
    }

    public function toggle(
        AllocationType $allocationType,
        ToggleAllocationTypeUseCase $toggleAllocationType,
    ): RedirectResponse {
        $allocationType = $toggleAllocationType->handle($allocationType);

        return back()->with(
            'status',
            $allocationType->name.' is now '.($allocationType->is_active ? 'active' : 'inactive').'.',
        );
    }
}
