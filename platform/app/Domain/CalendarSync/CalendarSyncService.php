<?php

declare(strict_types=1);

namespace App\Domain\CalendarSync;

use App\Domain\Notifications\NotificationConfig;
use App\Enums\AbsenceType;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\CalendarConnection;
use App\Models\CalendarEventLink;
use App\Models\ProviderAbsence;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;

/**
 * Dvosmjerna sinhronizacija termina pruzaoca sa vanjskim kalendarom (iza feature flag-a, vidi
 * CalendarSyncFeature).
 *
 *  - PUSH: potvrdjen/prijavljen/zavrsen termin se kreira ili azurira kao dogadjaj; otkazan, nedolazak ili
 *    vracen u zahtjev se brise. Veza termin <-> dogadjaj (calendar_event_links) cini poziv idempotentnim.
 *  - PULL: tudja zauzeca (dogadjaji koji NISU nastali iz naseg termina) postaju odsustvo pruzaoca
 *    (busy_mask_only, source=google), pa AvailabilityEngine ne nudi to vrijeme; nestala zauzeca se brisu.
 *
 * Greska vanjskog servisa nikad ne obara glavni tok: veza prelazi u `error` sa kratkom porukom.
 * Pozivati u tenant kontekstu biznisa.
 */
final class CalendarSyncService
{
    private const array SYNCED_STATUSES = [AppointmentStatus::Confirmed, AppointmentStatus::CheckedIn, AppointmentStatus::InProgress, AppointmentStatus::Completed];

    public function __construct(private readonly ExternalCalendar $calendar) {}

    /** Vraca broj veza koje su uspjesno azurirane. */
    public function pushAppointment(Appointment $appointment): int
    {
        if (! CalendarSyncFeature::googleEnabled() || $appointment->provider_id === null) {
            return 0;
        }

        $done = 0;

        foreach ($this->connections($appointment->provider_id, push: true) as $connection) {
            try {
                $this->pushTo($connection, $appointment);
                $this->markOk($connection);
                $done++;
            } catch (CalendarSyncException $e) {
                $this->markError($connection, $e->getMessage());
            }
        }

        return $done;
    }

    /** Vraca broj uvezenih zauzeca. */
    public function pullBusy(CalendarConnection $connection, ?CarbonImmutable $now = null): int
    {
        if (! CalendarSyncFeature::googleEnabled() || ! $connection->pull_enabled || $connection->status === 'disconnected') {
            return 0;
        }

        $now ??= CarbonImmutable::now();
        $to = $now->addDays(max(1, NotificationConfig::int('calendar_sync.pull_days_ahead', 60)));

        try {
            $blocks = $this->calendar->listBusy($connection, $now, $to);
        } catch (CalendarSyncException $e) {
            $this->markError($connection, $e->getMessage());

            return 0;
        }

        $seen = [];

        foreach ($blocks as $block) {
            if ($block->ours || $block->end->lessThanOrEqualTo($block->start)) {
                continue;
            }

            $seen[] = $block->externalId;
            $slot = new TimeRange($block->start, $block->end);
            $existing = ProviderAbsence::query()->where('provider_id', $connection->provider_id)->where('source', $connection->kind)->where('external_id', $block->externalId)->first();

            if ($existing instanceof ProviderAbsence) {
                $existing->forceFill(['slot' => $slot])->save();

                continue;
            }

            ProviderAbsence::create([
                'provider_id' => $connection->provider_id,
                'organization_id' => $connection->organization_id,
                'absence_type' => AbsenceType::Other,
                'slot' => $slot,
                'visibility' => 'busy_mask_only',
                'cross_practice_shared' => false,
                'source' => $connection->kind,
                'external_id' => $block->externalId,
            ]);
        }

        // Zauzeca koja vise ne postoje u vanjskom kalendaru (u prozoru uvoza) se uklanjaju.
        ProviderAbsence::query()
            ->where('provider_id', $connection->provider_id)
            ->where('organization_id', $connection->organization_id)
            ->where('source', $connection->kind)
            ->whereRaw('upper(slot) > ?', [$now->utc()->toIso8601String()])
            ->when($seen !== [], fn ($q) => $q->whereNotIn('external_id', $seen))
            ->delete();

        $this->markOk($connection);

        return count($seen);
    }

    private function pushTo(CalendarConnection $connection, Appointment $appointment): void
    {
        $link = CalendarEventLink::query()->where('connection_id', $connection->id)->where('appointment_id', $appointment->id)->first();

        if (! in_array($appointment->status, self::SYNCED_STATUSES, true)) {
            if ($link instanceof CalendarEventLink) {
                $this->calendar->deleteEvent($connection, $link->external_event_id);
                $link->delete();
            }

            return;
        }

        $event = $this->eventFor($appointment);

        if ($event === null) {
            return;
        }

        if ($link instanceof CalendarEventLink) {
            $this->calendar->updateEvent($connection, $link->external_event_id, $event);
            $link->forceFill(['synced_at' => now()])->save();

            return;
        }

        $externalId = $this->calendar->createEvent($connection, $event);
        CalendarEventLink::create([
            'organization_id' => $connection->organization_id,
            'connection_id' => $connection->id,
            'appointment_id' => $appointment->id,
            'external_event_id' => $externalId,
        ]);
    }

    private function eventFor(Appointment $appointment): ?ExternalEvent
    {
        $start = $appointment->slot->start;
        $end = $appointment->slot->end;

        if ($start === null || $end === null) {
            return null;
        }

        $appointment->loadMissing(['service', 'location']);
        $title = 'Termin'.($appointment->service !== null ? ' — '.$appointment->service->name : '');

        return new ExternalEvent($appointment->id, $title, CarbonImmutable::instance($start), CarbonImmutable::instance($end), $appointment->location?->name);
    }

    /**
     * @return list<CalendarConnection>
     */
    private function connections(string $providerId, bool $push): array
    {
        return array_values(CalendarConnection::query()
            ->where('provider_id', $providerId)
            ->where('status', '!=', 'disconnected')
            ->when($push, fn ($q) => $q->where('push_enabled', true))
            ->get()
            ->all());
    }

    private function markOk(CalendarConnection $connection): void
    {
        $connection->forceFill(['status' => 'active', 'last_error' => null, 'last_synced_at' => now()])->save();
    }

    private function markError(CalendarConnection $connection, string $message): void
    {
        $connection->forceFill(['status' => 'error', 'last_error' => mb_substr($message, 0, 200)])->save();
    }
}
