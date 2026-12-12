<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Messaging\ClientMessageSender;
use App\Domain\Notifications\NotificationConfig;
use App\Domain\Notifications\OutboundMessage;
use App\Domain\Notifications\ReminderLocaleResolver;
use App\Enums\WaitlistStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Models\WaitlistEntry;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\DB;

/**
 * Automatska ponuda oslobodjenog termina sa liste cekanja.
 *
 * Kad se termin otkaze ili klijent ne dodje, prvi odgovarajuci kandidat (ista usluga, lokacija,
 * zeljeni period; najveci prioritet pa najstariji upis) dobija poruku sa potpisanim linkom za
 * prihvatanje. Ponuda vazi `waitlist.offer_minutes` (default 120) ili do pocetka termina, sto je
 * ranije. Odbijanje ili istek nude isti termin sljedecem kandidatu. Prihvatanje ide kroz
 * BookingService (provjera dostupnosti, bez dvostrukog bookinga — Ustav §5). Sistem predlaze,
 * klijent potvrduje; osoblje ostaje u petlji kroz listu cekanja u panelu.
 */
final class WaitlistOfferService
{
    public const string TEMPLATE = 'waitlist_offer';

    public function __construct(
        private readonly ClientMessageSender $sender,
        private readonly BookingService $booking,
        private readonly UrlGenerator $urls,
        private readonly ReminderLocaleResolver $locales,
        private readonly AuditLogger $audit,
    ) {}

    /** Ima li smisla nuditi termin: buduci slot sa poznatom uslugom. Proslost nema sta da se ponudi. */
    public static function isOfferable(Appointment $freed): bool
    {
        $start = $freed->slot->start;

        return $freed->service_id !== null && $start !== null && $start->isFuture();
    }

    /** Ponuda za upravo oslobodjeni termin. Poziva se u tenant kontekstu otkazanog termina. */
    public function offerFreedSlot(Appointment $freed): ?WaitlistEntry
    {
        $start = $freed->slot->start;
        $end = $freed->slot->end;

        if ($freed->service_id === null || $start === null || $end === null || $start->isPast()) {
            return null;
        }

        return $this->offerSlot($freed->service_id, $freed->location_id, new TimeRange($start, $end), $freed->provider_id, []);
    }

    /**
     * @param  list<string>  $excludeEntryIds
     */
    public function offerSlot(string $serviceId, ?string $locationId, TimeRange $slot, ?string $providerId, array $excludeEntryIds): ?WaitlistEntry
    {
        $candidates = WaitlistEntry::query()
            ->where('service_id', $serviceId)
            ->where('status', WaitlistStatus::Waiting->value)
            ->when($locationId !== null, fn (Builder $q): Builder => $q->where(fn (Builder $w): Builder => $w->whereNull('location_id')->orWhere('location_id', $locationId)))
            ->when($excludeEntryIds !== [], fn (Builder $q): Builder => $q->whereNotIn('id', $excludeEntryIds))
            ->orderByDesc('priority')
            ->orderBy('created_at')
            ->get();

        foreach ($candidates as $entry) {
            if (! self::rangeAccepts($entry->preferred_range, $slot) || self::declined($entry, $slot)) {
                continue;
            }

            return $this->present($entry, $slot, $providerId, $locationId);
        }

        return null;
    }

    /**
     * Klijent prihvata ponudu: termin se rezervise kroz BookingService.
     *
     * @throws WaitlistOfferExpiredException
     * @throws SlotNoLongerAvailableException
     */
    public function accept(WaitlistEntry $entry): Appointment
    {
        $slot = $entry->offered_slot;
        $start = $slot?->start;
        $end = $slot?->end;

        if ($entry->status !== WaitlistStatus::Offered || $start === null || $end === null || $entry->offer_expires_at === null || $entry->offer_expires_at->isPast() || $entry->offered_provider_id === null) {
            throw new WaitlistOfferExpiredException;
        }

        $service = Service::query()->findOrFail($entry->service_id);
        $location = Location::query()->findOrFail($entry->location_id ?? throw new WaitlistOfferExpiredException);
        $engagement = ProviderEngagement::query()
            ->where('provider_id', $entry->offered_provider_id)
            ->where('location_id', $location->id)
            ->where('booking_enabled', true)
            ->first();

        if (! $engagement instanceof ProviderEngagement) {
            throw new SlotNoLongerAvailableException;
        }

        $appointment = DB::transaction(function () use ($entry, $service, $location, $engagement, $start, $end): Appointment {
            // Grupni termin: klijent postaje polaznik postojece sesije (ne novi individualni termin); sesija koja se u medjuvremenu popunila = termin vise nije slobodan.
            if (($service->group_capacity ?? 0) >= 2 && $entry->patient_identity_id !== null) {
                try {
                    $created = app(GroupSessionService::class)->join($service, $location, $engagement, $start, $end, $entry->patient_identity_id, 'waitlist');
                } catch (GroupSessionFullException $e) {
                    throw new SlotNoLongerAvailableException(previous: $e);
                }
            } else {
                $created = $this->booking->confirm($service, $location, $engagement, $start, $end, $entry->patient_identity_id, 'waitlist');
            }

            $entry->forceFill(['status' => WaitlistStatus::Booked])->save();

            return $created;
        });

        $this->record($entry, 'waitlist.offer_accepted');

        return $appointment;
    }

    /** Klijent odbija: ista ponuda ide sljedecem kandidatu, ovaj ostaje na listi. */
    public function decline(WaitlistEntry $entry): ?WaitlistEntry
    {
        if ($entry->status !== WaitlistStatus::Offered) {
            return null;
        }

        // Odbijen termin se pamti da se istom klijentu ne ponudi ponovo kad ga sljedeci kandidat ne iskoristi.
        $start = $entry->offered_slot?->start;

        if ($start !== null) {
            $entry->declined_offers = [...$entry->declined_offers, $start->utc()->toIso8601String()];
        }

        return $this->release($entry, WaitlistStatus::Waiting, 'waitlist.offer_declined');
    }

    /**
     * Istekle ponude: ponuda se zatvara kao `expired`, a termin ide sljedecem. Poziva se iz
     * komande waitlist:expire-offers (tenant kontekst po biznisu).
     */
    public function expireStale(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $count = 0;

        $stale = WaitlistEntry::query()
            ->where('status', WaitlistStatus::Offered->value)
            ->where('offer_expires_at', '<', $now)
            ->get();

        foreach ($stale as $entry) {
            $this->release($entry, WaitlistStatus::Expired, 'waitlist.offer_expired');
            $count++;
        }

        return $count;
    }

    /** Potpisan link za prihvatanje/odbijanje; vazi do isteka ponude. */
    public function link(WaitlistEntry $entry): ?string
    {
        if ($entry->offer_expires_at === null) {
            return null;
        }

        return $this->urls->temporarySignedRoute('waitlist.offer', $entry->offer_expires_at, [
            'organization' => $entry->organization_id,
            'entry' => $entry->id,
        ]);
    }

    private function present(WaitlistEntry $entry, TimeRange $slot, ?string $providerId, ?string $locationId): WaitlistEntry
    {
        $now = CarbonImmutable::now();
        $minutes = max(5, NotificationConfig::int('scheduling.waitlist.offer_minutes', 120));
        $expires = $now->addMinutes($minutes);

        if ($slot->start !== null && $slot->start->lessThan($expires)) {
            $expires = $slot->start;
        }

        $entry->forceFill([
            'status' => WaitlistStatus::Offered,
            'location_id' => $entry->location_id ?? $locationId,
            'offered_slot' => $slot,
            'offered_provider_id' => $providerId,
            'offered_at' => $now,
            'offer_expires_at' => $expires,
            'offer_notified' => false,
        ])->save();

        $entry->offer_notified = $this->notify($entry, $slot);
        $entry->save();
        $this->record($entry, 'waitlist.offered');

        return $entry;
    }

    private function notify(WaitlistEntry $entry, TimeRange $slot): bool
    {
        $patient = PatientIdentity::query()->with('user')->find($entry->patient_identity_id);
        $organization = Organization::query()->find($entry->organization_id);
        $location = $entry->location_id !== null ? Location::query()->find($entry->location_id) : null;
        $url = $this->link($entry);

        if (! $patient instanceof PatientIdentity || ! $organization instanceof Organization || $url === null || $slot->start === null) {
            return false;
        }

        $locale = $this->locales->resolveFor($patient, $location->country_code ?? $organization->country_code);
        $time = $slot->start->setTimezone($location instanceof Location ? $location->timezone : NotificationConfig::string('app.timezone', 'UTC'))->format('d.m.Y. H:i');
        $deadline = ($entry->offer_expires_at ?? $slot->start)->setTimezone($location instanceof Location ? $location->timezone : NotificationConfig::string('app.timezone', 'UTC'))->format('H:i');
        $name = trim((string) ($organization->public_name ?? $organization->legal_name));
        $text = trans('growth.waitlist.message', ['practice' => $name, 'time' => $time, 'deadline' => $deadline, 'url' => $url], $locale);
        $text = is_string($text) && ! str_starts_with($text, 'growth.') ? $text : trans('growth.waitlist.message', ['practice' => $name, 'time' => $time, 'deadline' => $deadline, 'url' => $url], 'bs');

        return $this->sender->send($entry->organization_id, $patient, new OutboundMessage(self::TEMPLATE, (string) $text, [$name, $time, $url]), self::TEMPLATE);
    }

    private function release(WaitlistEntry $entry, WaitlistStatus $next, string $audit): ?WaitlistEntry
    {
        $slot = $entry->offered_slot;
        $providerId = $entry->offered_provider_id;
        $locationId = $entry->location_id;
        $entry->forceFill(['status' => $next, 'offered_slot' => null, 'offered_provider_id' => null, 'offered_at' => null, 'offer_expires_at' => null, 'offer_notified' => false])->save();
        $this->record($entry, $audit);

        if (! $slot instanceof TimeRange || $slot->start === null || $slot->start->isPast()) {
            return null;
        }

        return $this->offerSlot($entry->service_id, $locationId, $slot, $providerId, [$entry->id]);
    }

    private static function declined(WaitlistEntry $entry, TimeRange $slot): bool
    {
        return $slot->start !== null && in_array($slot->start->utc()->toIso8601String(), $entry->declined_offers, true);
    }

    /**
     * Zeljeni period null = bilo kada; inace ponuda mora pasti unutar perioda.
     */
    private static function rangeAccepts(?TimeRange $preferred, TimeRange $slot): bool
    {
        if (! $preferred instanceof TimeRange || $slot->start === null) {
            return true;
        }

        return ($preferred->start === null || $slot->start->greaterThanOrEqualTo($preferred->start))
            && ($preferred->end === null || $slot->start->lessThan($preferred->end));
    }

    private function record(WaitlistEntry $entry, string $action): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'waitlist_entries',
            resourceId: $entry->id,
            patientIdentityId: $entry->patient_identity_id,
            purpose: 'scheduling',
            consentGrantId: null,
            result: 'success',
            context: ['service_id' => $entry->service_id],
            actorUserId: null,
            actingOrganizationId: $entry->organization_id,
        ));
        $this->audit->flush();
    }
}
