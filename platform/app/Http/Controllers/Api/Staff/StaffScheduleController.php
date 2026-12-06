<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Identity\OwnerAsDentistService;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\OrganizationPatientRecord;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * `GET /staff/locations` i `GET /staff/appointments` — dnevni raspored za aplikaciju osoblja
 * (ADR-0018 v1, samo citanje). Po terminu: vrijeme, status, ime pacijenta, usluga, stomatolog,
 * ID kartona i broj upozorenja. Bez klinickog sadrzaja; detalj kartona ide kroz
 * `/staff/patients/{record}` (sazetak upozorenja).
 */
final class StaffScheduleController
{
    /**
     * Statusi koji zauzimaju vrijeme (isti skup kao kalendar u panelu).
     */
    private const array VISIBLE = ['requested', 'held', 'confirmed', 'checked_in', 'in_progress', 'completed'];

    public function locations(): JsonResponse
    {
        Gate::authorize('viewAny', Appointment::class);

        return response()->json(['data' => Location::query()->orderBy('name')->get()->map(fn (Location $l): array => [
            'id' => $l->id,
            'name' => $l->name,
            'city' => $l->city,
            'timezone' => $l->timezone,
        ])->values()->all()]);
    }

    public function appointments(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Appointment::class);

        $location = is_string($request->query('location_id'))
            ? Location::query()->find($request->query('location_id'))
            : Location::query()->orderBy('name')->first();

        abort_unless($location instanceof Location, 404);

        $tz = $location->timezone;
        $date = $request->query('date');
        $day = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
            ? CarbonImmutable::parse($date, $tz)->startOfDay()
            : CarbonImmutable::now($tz)->startOfDay();

        $user = $request->user();
        $mineProvider = null;

        if ($request->boolean('mine') && $user instanceof User) {
            $org = app(TenantContext::class)->id();
            $mineProvider = $org !== null ? OwnerAsDentistService::providerFor($user, $org)?->id : null;
        }

        $appointments = Appointment::query()
            ->with(['patientIdentity', 'service', 'provider'])
            ->where('location_id', $location->id)
            ->whereIn('status', self::VISIBLE)
            ->when($request->boolean('mine'), fn ($q) => $q->where('provider_id', $mineProvider ?? '00000000-0000-0000-0000-000000000000'))
            ->whereRaw('slot && tstzrange(?, ?)', [$day->utc(), $day->addDay()->utc()])
            ->orderByRaw('lower(slot)')
            ->get();

        $records = OrganizationPatientRecord::query()
            ->whereIn('patient_identity_id', $appointments->pluck('patient_identity_id')->filter()->unique()->values())
            ->get()
            ->keyBy('patient_identity_id');

        return response()->json([
            'date' => $day->toDateString(),
            'location' => ['id' => $location->id, 'name' => $location->name],
            'data' => $appointments->map(function (Appointment $a) use ($records, $tz): array {
                $record = $a->patient_identity_id !== null ? $records->get($a->patient_identity_id) : null;
                $alerts = $record instanceof OrganizationPatientRecord ? ($record->alerts_summary ?? []) : [];

                return [
                    'id' => $a->id,
                    'starts_at' => $a->slot->start?->setTimezone($tz)->toIso8601String(),
                    'ends_at' => $a->slot->end?->setTimezone($tz)->toIso8601String(),
                    'status' => $a->status->value,
                    'patient_name' => EncryptedBinary::decrypt($a->patientIdentity?->legal_name_enc),
                    'service' => $a->service?->name,
                    'provider' => $a->provider?->display_name,
                    'record_id' => $record instanceof OrganizationPatientRecord ? $record->id : null,
                    'alerts_count' => count($alerts),
                    'has_critical_alert' => collect($alerts)->contains(fn ($x): bool => is_array($x) && (($x['critical'] ?? false) === true)),
                ];
            })->values()->all(),
        ]);
    }
}
