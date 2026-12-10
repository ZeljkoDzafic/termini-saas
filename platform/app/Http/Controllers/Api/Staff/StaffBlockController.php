<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Domain\Availability\AbsenceService;
use App\Domain\Identity\OwnerAsDentistService;
use App\Models\ProviderAbsence;
use App\Models\ProviderEngagement;
use App\Models\User;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Blokade vremena (odsustva) iz mobilne aplikacije (spec 004 X21): lista i unos za SOPSTVENOG
 * pruzaoca; ne moze se blokirati tudje vrijeme. Unos ide kroz AbsenceService kao i u panelu.
 */
final class StaffBlockController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ProviderAbsence::class);
        $provider = $this->ownProviderId($request);

        $rows = ProviderAbsence::query()
            ->where('provider_id', $provider ?? '00000000-0000-0000-0000-000000000000')
            ->whereRaw('upper(slot) > ?', [now()->utc()])
            ->orderByRaw('lower(slot)')
            ->get();

        return response()->json(['data' => $rows->map(fn (ProviderAbsence $a): array => [
            'id' => $a->id,
            'type' => $a->absence_type,
            'starts_at' => $a->slot->start?->toIso8601String(),
            'ends_at' => $a->slot->end?->toIso8601String(),
            'note' => $a->note,
        ])->values()->all()]);
    }

    public function store(Request $request, AbsenceService $absences): JsonResponse
    {
        Gate::authorize('create', ProviderAbsence::class);

        $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'type' => ['nullable', 'in:annual_leave,sick,training,other'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $providerId = $this->ownProviderId($request);
        abort_if($providerId === null, 403);

        $engagement = ProviderEngagement::query()->where('provider_id', $providerId)->first();
        abort_unless($engagement instanceof ProviderEngagement, 403);

        $result = $absences->createWithinEngagement($engagement, [
            'absence_type' => $request->filled('type') ? $request->string('type')->toString() : 'other',
            'slot' => new TimeRange(CarbonImmutable::parse($request->string('starts_at')->toString()), CarbonImmutable::parse($request->string('ends_at')->toString())),
            'visibility' => 'busy_mask_only',
            'cross_practice_shared' => false,
            'note' => $request->filled('note') ? $request->string('note')->toString() : null,
        ]);

        return response()->json(['data' => ['id' => $result['absence']->id, 'clipped' => $result['clipped']]], 201);
    }

    private function ownProviderId(Request $request): ?string
    {
        $user = $request->user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null ? OwnerAsDentistService::providerFor($user, $org)?->id : null;
    }
}
