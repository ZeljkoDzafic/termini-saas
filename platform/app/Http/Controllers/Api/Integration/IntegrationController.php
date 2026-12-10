<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Integration;

use App\Models\Appointment;
use App\Models\Location;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Integracioni API biznisa (port iz dental-saas PX-43), autentikacija API kljucem (AuthenticateApiKey). Namjerno
 * UZAK: samo lokacije i zauzetost termina, BEZ podataka o pacijentu, usluzi ni klinickog sadrzaja
 * (pravilo 7). Svaki upit je scope-an na organizaciju iz kljuca (global scope + RLS).
 */
final class IntegrationController
{
    private const array VISIBLE = ['requested', 'held', 'confirmed', 'checked_in', 'in_progress', 'completed'];

    public function locations(): JsonResponse
    {
        return response()->json(['data' => Location::query()->orderBy('name')->get()->map(fn (Location $l): array => [
            'id' => $l->id,
            'name' => $l->name,
            'city' => $l->city,
            'timezone' => $l->timezone,
        ])->values()->all()]);
    }

    public function appointments(Request $request): JsonResponse
    {
        $location = is_string($request->query('location_id'))
            ? Location::query()->find($request->query('location_id'))
            : Location::query()->orderBy('name')->first();

        abort_unless($location instanceof Location, 404);

        $tz = $location->timezone;
        $date = $request->query('date');
        $day = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
            ? CarbonImmutable::parse($date, $tz)->startOfDay()
            : CarbonImmutable::now($tz)->startOfDay();

        $appointments = Appointment::query()
            ->where('location_id', $location->id)
            ->whereIn('status', self::VISIBLE)
            ->whereRaw('slot && tstzrange(?, ?)', [$day->utc(), $day->addDay()->utc()])
            ->orderByRaw('lower(slot)')
            ->get();

        return response()->json([
            'date' => $day->toDateString(),
            'location' => ['id' => $location->id, 'name' => $location->name],
            'data' => $appointments->map(fn (Appointment $a): array => [
                'id' => $a->id,
                'starts_at' => $a->slot->start?->setTimezone($tz)->toIso8601String(),
                'ends_at' => $a->slot->end?->setTimezone($tz)->toIso8601String(),
                'status' => $a->status->value,
                'provider_id' => $a->provider_id,
            ])->values()->all(),
        ]);
    }
}
