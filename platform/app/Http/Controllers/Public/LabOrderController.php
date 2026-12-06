<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Clinical\Lab\LabOrderService;
use App\Models\LabOrder;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Stranica naloga za zubotehnicku laboratoriju (spec 002 PX-18), preko potpisanog linka.
 */
final class LabOrderController
{
    public function show(Request $request, string $organization, string $order, LabOrderService $service): View
    {
        $org = Organization::query()->whereKey($organization)->firstOrFail();

        return $service->forLab($org->id, $order, fn (LabOrder $record): View => view('public.lab-order', [
            'practice' => $org->public_name,
            'order' => $record,
            'initials' => LabOrderService::initials($record),
            'action' => $request->fullUrl(),
        ]));
    }

    public function update(Request $request, string $organization, string $order, LabOrderService $service): RedirectResponse
    {
        $request->validate([
            'status' => ['required', 'in:'.implode(',', LabOrderService::LAB_STATUSES)],
            'lab_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'due_date' => ['nullable', 'date'],
            'lab_note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $service->labUpdate(
                $organization,
                $order,
                $request->string('status')->toString(),
                $request->filled('lab_price') ? $request->string('lab_price')->toString() : null,
                $request->filled('due_date') ? $request->string('due_date')->toString() : null,
                $request->filled('lab_note') ? $request->string('lab_note')->toString() : null,
            );
        } catch (InvalidArgumentException) {
            return redirect()->to($request->fullUrl())->withErrors(['status' => __('ui.lab_closed')]);
        }

        return redirect()->to($request->fullUrl())->with('lab_saved', true);
    }
}
