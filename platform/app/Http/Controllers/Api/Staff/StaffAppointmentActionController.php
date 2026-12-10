<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\IndirectBookingService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\ProviderEngagement;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * Mobilna aplikacija osoblja (spec 004 X21): potvrda zahtjeva i otkazivanje termina. Isti servisi i
 * ista policy kao web panel (`AppointmentPolicy::update`), pa API nema vlastitu autorizacionu granu;
 * `ResolveApiTenant` vec drzi tenant kontekst. Termin tudje organizacije daje 404 (global scope + RLS).
 */
final class StaffAppointmentActionController
{
    public function confirm(string $appointment, IndirectBookingService $indirect): JsonResponse
    {
        $model = Appointment::query()->with(['location', 'service'])->whereKey($appointment)->firstOrFail();
        Gate::authorize('update', $model);

        $service = $model->service;
        $location = $model->location;

        if ($model->status !== AppointmentStatus::Requested || ! $service instanceof Service || ! $location instanceof Location || $model->provider_id === null) {
            return response()->json(['message' => 'cannot_confirm'], 422);
        }

        $engagement = ProviderEngagement::query()->where('provider_id', $model->provider_id)->where('location_id', $location->id)->first();

        if (! $engagement instanceof ProviderEngagement) {
            return response()->json(['message' => 'no_engagement'], 422);
        }

        $start = CarbonImmutable::instance($model->slot->start ?? now());
        $end = CarbonImmutable::instance($model->slot->end ?? $start->addMinutes($service->duration_min ?? 30));

        try {
            $confirmed = $indirect->confirm($model, $service, $location, $engagement, $start, $end);
        } catch (SlotNoLongerAvailableException) {
            return response()->json(['message' => 'slot_unavailable'], 409);
        } catch (RuntimeException) {
            return response()->json(['message' => 'cannot_confirm'], 422);
        }

        return response()->json(['data' => ['id' => $confirmed->id, 'status' => $confirmed->status->value]]);
    }

    public function cancel(Request $request, string $appointment, CancellationService $cancellations): JsonResponse
    {
        $model = Appointment::query()->whereKey($appointment)->firstOrFail();
        Gate::authorize('update', $model);

        if (! in_array($model->status, [AppointmentStatus::Requested, AppointmentStatus::Held, AppointmentStatus::Confirmed], true)) {
            return response()->json(['message' => 'cannot_cancel'], 422);
        }

        $cancellations->cancel($model, 'staff_mobile', (bool) $request->boolean('offer_to_waitlist', true));

        return response()->json(['data' => ['id' => $model->id, 'status' => AppointmentStatus::Cancelled->value]]);
    }
}
