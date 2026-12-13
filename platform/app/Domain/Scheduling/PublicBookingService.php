<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Billing\Deposits\DepositCheckout;
use App\Domain\Billing\Deposits\DepositNotPayableException;
use App\Domain\Billing\Deposits\DepositRequirement;
use App\Domain\Billing\Deposits\DepositService;
use App\Domain\Billing\Gateway\GatewayCustomer;
use App\Domain\BookingChannels\BookingAttribution;
use App\Domain\BookingChannels\BookingLinkResolver;
use App\Domain\Clinical\Patient\PatientRegistrar;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Crm\ClientBookingGuard;
use App\Domain\Forms\IntakeFormService;
use App\Domain\Marketplace\SlotDiscoveryService;
use App\Domain\Notifications\Marketing\MarketingConsentService;
use App\Enums\AppointmentStatus;
use App\Enums\BookingMode;
use App\Enums\DepositStatus;
use App\Enums\WaitlistStatus;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\AppointmentDeposit;
use App\Models\Location;
use App\Models\MarketingConsent;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\PresetForm;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Models\ServiceVariant;
use App\Models\WaitlistEntry;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Online zakazivanje pacijenta sa javnog profila (spec 002 UX-05 / PX-06). Izvor je uvijek
 * `public_web`; `direct` usluga se odmah potvrdjuje kroz BookingService (licenca, resursi,
 * exclusion constraint), `indirect` postaje zahtjev koji recepcija potvrdjuje.
 *
 * Pacijent smije uzeti SAMO slot iz javne projekcije slobode (SlotDiscoveryService): tako hitna
 * rezerva i nejavne usluge ostaju nedostupne i kad klijent posalje proizvoljno vrijeme.
 */
final class PublicBookingService
{
    public const string SOURCE = 'public_web';

    public function __construct(
        private readonly SlotDiscoveryService $slots,
        private readonly BookingService $booking,
        private readonly IndirectBookingService $indirect,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
        private readonly PatientRegistrar $registrar,
        private readonly BookingLimitGuard $limits,
        private readonly BookingLinkResolver $links,
        private readonly ClientBookingGuard $clientGuard,
        private readonly DepositService $deposits,
    ) {}

    /**
     * Javno vidljiva lokacija i njena javna usluga, ili null (ista poruka za sve slucajeve).
     */
    public static function publicService(Location $location, string $serviceId): ?Service
    {
        return Service::withoutTenantScope()
            ->where('id', $serviceId)
            ->where('organization_id', $location->organization_id)
            ->where('public', true)
            ->where('booking_mode', '!=', BookingMode::StaffOnly->value)
            ->first();
    }

    /**
     * Prijavljen pacijent: `direct` usluga se odmah potvrdjuje, `indirect` postaje zahtjev.
     *
     * @throws SlotNoLongerAvailableException
     */
    /**
     * Aktivne varijante javne usluge (ADR T-0001 korak 1); `service_variants` su pod RLS-om biznisa pa se citaju u njegovom kontekstu.
     *
     * @return Collection<int, ServiceVariant>
     */
    public static function publicVariants(Location $location, Service $service): Collection
    {
        // Usluga sa fazama ima fiksno trajanje iz faza, pa ne nudi varijante (trajanje varijante bi se sukobilo sa fazama).
        /** @var Collection<int, ServiceVariant> $variants */
        $variants = RunsInTenant::run($location->organization_id, static fn (): Collection => $service->phases()->exists()
            ? new Collection
            : ServiceVariant::query()
                ->where('service_id', $service->id)
                ->where('active', true)
                ->orderBy('position')
                ->orderBy('name')
                ->get());

        return $variants;
    }

    /**
     * Javna usluga sa izabranom varijantom (trajanje varijante). Usluga sa varijantama traci izbor varijante; nepoznata
     * ili neaktivna varijanta daje null.
     */
    public static function publicEffectiveService(Location $location, string $serviceId, ?string $variantId): ?Service
    {
        $service = self::publicService($location, $serviceId);

        if (! $service instanceof Service) {
            return null;
        }

        $variants = self::publicVariants($location, $service);

        if ($variants->isEmpty()) {
            return $service;
        }

        $variant = $variantId !== null ? $variants->firstWhere('id', $variantId) : null;

        return $variant instanceof ServiceVariant ? EffectiveService::of($service, $variant) : null;
    }

    public function book(Location $location, Service $service, CarbonImmutable $start, string $providerId, PatientIdentity $patient, ?BookingAttribution $attribution = null): Appointment
    {
        return $this->within($location, function () use ($location, $service, $start, $providerId, $patient, $attribution): Appointment {
            // Klijent kojem je biznis blokirao online zakazivanje (nedolasci ili rucno): telefonom ili na recepciji.
            $this->clientGuard->assertMayBookOnline($patient->id);

            // Dupli klik / ponovljen zahtjev vraca isti termin (prije provjere slobode, jer je
            // slot sada zauzet upravo tim terminom).
            $existing = $this->duplicate($location, $patient, $start);

            if ($existing instanceof Appointment) {
                return $existing;
            }

            $end = $this->offeredEnd($location, $service, $start, $providerId);
            $this->limits->assertWithinLimits($location, $service, $providerId, $start);

            // Pacijent je sam izabrao ordinaciju (prijavljen nalog): to zasniva odnos lijecenja sa
            // LOKALNIM kartonom ove ordinacije (ADR-0002); istorija iz drugih ordinacija i dalje
            // trazi posebnu saglasnost.
            $this->relate($location, $patient, 'patient_booking', verified: true);

            if ($service->booking_mode === BookingMode::Direct) {
                $engagement = $this->engagement($providerId, $location, $start);

                if (! $engagement instanceof ProviderEngagement) {
                    throw new SlotNoLongerAvailableException('Odabrani termin više nije dostupan.');
                }

                // Grupni termin (T-0001 korak 4): klijent se prijavljuje na sesiju (nova ili postojeca sa slobodnim mjestom).
                if (($service->group_capacity ?? 0) >= 2) {
                    // Depozit je po polazniku: mjesto se drzi (`pending_deposit`) do uplate, sesija ostaje potvrdjena.
                    $groupDeposit = $this->deposits->requirementFor($service, $location);

                    return $this->attribute(app(GroupSessionService::class)->join($service, $location, $engagement, $start, $end, $patient->id, self::SOURCE, $groupDeposit instanceof DepositRequirement ? $patient : null, $groupDeposit), $location, $attribution);
                }

                // T-10: usluga sa depozitom se NE potvrdjuje odmah: termin se drzi (`held`) do uplate
                // depozita ili isteka roka. Bez upotrebljivog platnog provajdera/plana depozita nema.
                $requirement = $this->deposits->requirementFor($service, $location);

                if ($requirement instanceof DepositRequirement) {
                    $held = $this->deposits->hold($service, $location, $engagement, $start, $end, $patient, $requirement, self::SOURCE)->appointment ?? throw new SlotNoLongerAvailableException('Odabrani termin više nije dostupan.');

                    return $this->attribute($held, $location, $attribution);
                }

                return $this->attribute($this->booking->confirm($service, $location, $engagement, $start, $end, $patient->id, self::SOURCE), $location, $attribution);
            }

            return $this->attribute($this->indirect->request($service, $location, $start, $end, $patient->id, Provider::query()->find($providerId), self::SOURCE), $location, $attribution);
        });
    }

    /**
     * Uplata depozita za termin koji ceka depozit (`held`): hostovana forma provajdera, ili null kad
     * termin ne ceka depozit. Ide u tenant transakciji jer je javni zahtjev bez tenant konteksta.
     *
     * @throws DepositNotPayableException kad se depozit vise ne moze platiti (pozivalac oslobadja termin)
     */
    public function depositCheckout(Appointment $appointment, PatientIdentity $patient, ?string $email): ?DepositCheckout
    {
        $location = $this->locationOf($appointment);

        if (! $location instanceof Location) {
            return null;
        }

        return $this->within($location, function () use ($appointment, $patient, $email, $location): ?DepositCheckout {
            $deposit = $this->pendingDeposit($appointment, $patient);

            if (! $deposit instanceof AppointmentDeposit || $deposit->status !== DepositStatus::Pending) {
                return null;
            }

            $name = EncryptedBinary::decrypt($patient->legal_name_enc);

            return $this->deposits->checkout($deposit, new GatewayCustomer($name !== null && $name !== '' ? $name : 'Klijent', $email), $location->patient_cancel_notice_hours);
        });
    }

    /**
     * Da li termin (ili mjesto polaznika grupnog termina) ceka uplatu depozita od ovog klijenta.
     */
    public function awaitsDeposit(Appointment $appointment, PatientIdentity $patient): bool
    {
        $location = $this->locationOf($appointment);

        if (! $location instanceof Location) {
            return false;
        }

        return $this->within($location, function () use ($appointment, $patient): bool {
            $deposit = $this->pendingDeposit($appointment, $patient);

            return $deposit instanceof AppointmentDeposit && $deposit->status === DepositStatus::Pending;
        });
    }

    /**
     * Klijent je odustao od uplate (ili platni provajder nije dostupan): termin (ili mjesto polaznika) se oslobadja odmah.
     */
    public function releaseDeposit(Appointment $appointment, ?PatientIdentity $patient = null): void
    {
        $location = $this->locationOf($appointment);

        if (! $location instanceof Location) {
            return;
        }

        $this->within($location, function () use ($appointment, $patient): void {
            $deposit = $patient instanceof PatientIdentity
                ? $this->pendingDeposit($appointment, $patient)
                : AppointmentDeposit::query()->where('appointment_id', $appointment->id)->whereNull('attendee_id')->first();

            if ($deposit instanceof AppointmentDeposit) {
                $this->deposits->release($deposit, 'abandoned');
            }
        });
    }

    /**
     * Depozit koji ceka ovog klijenta: za individualni termin (`held`) po terminu, za grupni po mjestu polaznika.
     */
    private function pendingDeposit(Appointment $appointment, PatientIdentity $patient): ?AppointmentDeposit
    {
        if ($appointment->status === AppointmentStatus::Held) {
            return AppointmentDeposit::query()->where('appointment_id', $appointment->id)->whereNull('attendee_id')->first();
        }

        $attendee = AppointmentAttendee::query()
            ->where('appointment_id', $appointment->id)
            ->where('patient_identity_id', $patient->id)
            ->where('status', AppointmentAttendee::PENDING_DEPOSIT)
            ->first();

        return $attendee instanceof AppointmentAttendee
            ? AppointmentDeposit::query()->where('attendee_id', $attendee->id)->first()
            : null;
    }

    /**
     * Gost bez naloga (ime + telefon): UVIJEK samo zahtjev koji recepcija potvrdjuje telefonom,
     * nikad automatska potvrda, ni za `direct` uslugu (zastita od laznih rezervacija). Identitet
     * je novi i neverifikovan; recepcija ga spaja sa postojecim kartonom ako treba (dedup).
     *
     * @throws SlotNoLongerAvailableException
     */
    public function requestAsGuest(Location $location, Service $service, CarbonImmutable $start, string $providerId, string $name, string $phone, ?BookingAttribution $attribution = null): Appointment
    {
        $end = $this->offeredEnd($location, $service, $start, $providerId);

        return $this->within($location, function () use ($location, $service, $start, $end, $providerId, $name, $phone, $attribution): Appointment {
            $this->limits->assertWithinLimits($location, $service, $providerId, $start);
            $patient = $this->registrar->registerGlobalIdentity(['legal_name' => $name, 'contact' => $phone]);
            $this->relate($location, $patient, 'guest_request', verified: false);

            // Grupni termin bez depozita: gost bez naloga se odmah prijavljuje kao polaznik (sesija sa slobodnim mjestom). Sa depozitom ili
            // indirektnim nacinom potvrde ostaje zahtjev koji potvrdjuje osoblje (placanje depozita traci nalog).
            if ($service->booking_mode === BookingMode::Direct && ($service->group_capacity ?? 0) >= 2 && ! $this->deposits->requirementFor($service, $location) instanceof DepositRequirement) {
                $engagement = $this->engagement($providerId, $location, $start);

                if ($engagement instanceof ProviderEngagement) {
                    return $this->attribute(app(GroupSessionService::class)->join($service, $location, $engagement, $start, $end, $patient->id, self::SOURCE), $location, $attribution);
                }
            }

            return $this->attribute($this->indirect->request($service, $location, $start, $end, $patient->id, Provider::query()->find($providerId), self::SOURCE), $location, $attribution);
        });
    }

    /**
     * Lista cekanja za popunjen grupni termin: klijent (sa nalogom ili gost sa imenom i telefonom) dobija ponudu kad se oslobodi mjesto na toj sesiji
     * (`GroupSessionService::dropAttendee` nudi mjesto prvom na listi; prihvatanje ide kroz `GroupSessionService::join`). Isti klijent ne upisuje se dva puta.
     *
     * @throws \InvalidArgumentException kad usluga nije grupna
     */
    public function joinGroupWaitlist(Location $location, Service $service, CarbonImmutable $start, ?PatientIdentity $patient, string $name = '', string $phone = ''): WaitlistEntry
    {
        if (($service->group_capacity ?? 0) < 2) {
            throw new \InvalidArgumentException('Usluga nije grupna.');
        }

        return $this->within($location, function () use ($location, $service, $start, $patient, $name, $phone): WaitlistEntry {
            $identity = $patient;

            if (! $identity instanceof PatientIdentity) {
                $identity = $this->registrar->registerGlobalIdentity(['legal_name' => $name, 'contact' => $phone]);
                $this->relate($location, $identity, 'guest_request', verified: false);
            } else {
                $this->clientGuard->assertMayBookOnline($identity->id);
                $this->relate($location, $identity, 'patient_booking', verified: true);
            }

            $range = new TimeRange($start, $start->addMinutes($service->duration_min));

            $existing = WaitlistEntry::query()
                ->where('patient_identity_id', $identity->id)
                ->where('service_id', $service->id)
                ->where('location_id', $location->id)
                ->where('status', WaitlistStatus::Waiting->value)
                ->get()
                ->first(fn (WaitlistEntry $e): bool => $e->preferred_range?->start?->equalTo($start) === true);

            return $existing ?? app(WaitlistService::class)->join($identity->id, $service, $location, $range);
        });
    }

    /**
     * Upisuje izvor rezervacije (kratki link i UTM kopija). Poziva se unutar tenant transakcije;
     * kod koji ne pripada lokaciji se ignorise.
     */
    private function attribute(Appointment $appointment, Location $location, ?BookingAttribution $attribution): Appointment
    {
        if (! $attribution instanceof BookingAttribution || $attribution->isEmpty()) {
            return $appointment;
        }

        $appointment->forceFill([
            'booking_link_id' => $this->links->linkIdForBooking($attribution->linkCode, $location),
            'utm' => $attribution->utm === [] ? null : $attribution->utm,
        ])->save();

        return $appointment;
    }

    private function offeredEnd(Location $location, Service $service, CarbonImmutable $start, string $providerId): CarbonImmutable
    {
        // Klijent moze poslati proizvoljno vrijeme; engine ne iskljucuje proslost, pa to radi
        // server, po pravilima lokacije (minimalna najava, najvise dana unaprijed).
        [$earliest, $latest] = SlotDiscoveryService::bookingWindow($location, null, $service);

        if ($start->lessThan($earliest) || $start->greaterThan($latest)) {
            throw new SlotNoLongerAvailableException('Termin je u prošlosti, preblizu ili predaleko za online zakazivanje.');
        }

        // Mreza slotova krece od pocetka prozora + bafer prije usluge (AvailabilityEngine::
        // shrinkEdges), pa prozor pocinje tacno bafer prije izabranog pocetka; inace usluga sa
        // baferom nikad ne bi nasla svoj slot (nalaz Codex review-a na PR #9).
        $windowStart = $start->subMinutes(max(0, $service->buffer_before_min ?? 0));
        $offered = collect($this->slots->publicFreeSlots($location, $service, $windowStart, $start->addHours(12)))
            ->first(fn (array $slot): bool => $slot['provider_id'] === $providerId && CarbonImmutable::parse($slot['starts_at'])->equalTo($start));

        if ($offered === null) {
            throw new SlotNoLongerAvailableException('Termin vise nije javno slobodan.');
        }

        return CarbonImmutable::parse($offered['ends_at']);
    }

    /**
     * Klijent je na formi za zakazivanje sam oznacio pristanak na cestitke i pozive na ponovni termin. Upisuje se u
     * kontekstu biznisa kod kojeg zakazuje (izvor `online_booking`), uz audit; bez oznake se nista ne upisuje.
     */
    public function recordMarketingConsent(Location $location, string $patientIdentityId): void
    {
        $this->within($location, fn () => app(MarketingConsentService::class)->grantAll($patientIdentityId, MarketingConsent::SOURCE_ONLINE_BOOKING));
    }

    /**
     * Potpisan link na javnu formu prvog dolaska (preset_forms obrazac `intake`) kad biznis ima takvu formu, inace
     * null. Pokazuje se na potvrdi online zakazivanja; potpis je isti kao na QR kodu na recepciji (`public.intake`).
     */
    public function intakeFormUrl(Location $location): ?string
    {
        $has = $this->within($location, static fn (): bool => PresetForm::query()->where('form_key', IntakeFormService::FORM_KEY)->exists());

        return $has ? URL::signedRoute('public.intake', ['location' => $location->id]) : null;
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    private function within(Location $location, \Closure $callback): mixed
    {
        return DB::transaction(function () use ($location, $callback): mixed {
            $this->variable->set($location->organization_id);

            return $this->tenant->runFor($location->organization_id, $callback);
        });
    }

    private function duplicate(Location $location, PatientIdentity $patient, CarbonImmutable $start): ?Appointment
    {
        return Appointment::query()
            ->where('location_id', $location->id)
            ->where('patient_identity_id', $patient->id)
            ->whereIn('status', [AppointmentStatus::Requested->value, AppointmentStatus::Confirmed->value, AppointmentStatus::Held->value])
            ->whereRaw('lower(slot) = ?', [$start->utc()->toIso8601String()])
            ->first();
    }

    private function relate(Location $location, PatientIdentity $patient, string $method, bool $verified): void
    {
        $relationship = PracticeRelationship::query()->firstOrCreate(
            ['organization_id' => $location->organization_id, 'patient_identity_id' => $patient->id],
            ['status' => 'active', 'verification_method' => $method, 'verified_at' => $verified ? now() : null],
        );

        if ($relationship->status !== 'active') {
            $relationship->forceFill(['status' => 'active'])->save();
        }

        $this->registrar->registerAtOrganization($patient, $location->organization_id);
    }

    private function engagement(string $providerId, Location $location, CarbonImmutable $on): ?ProviderEngagement
    {
        $day = $on->setTimezone($location->timezone)->toDateString();

        return ProviderEngagement::query()
            ->where('provider_id', $providerId)
            ->where('location_id', $location->id)
            ->where('booking_enabled', true)
            ->where('starts_on', '<=', $day)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $day))
            ->first();
    }

    /**
     * Lokacija termina za tokove bez tenant konteksta (platni povratak, odustajanje od depozita). Lokacija je mozda u medjuvremenu skinuta sa javnog
     * imenika, a RLS bez konteksta vidi samo objavljene lokacije, pa se trazi u sistemskom kontekstu; pristup vec daje sam termin (potpisan link).
     */
    private function locationOf(Appointment $appointment): ?Location
    {
        return CrossTenantAccess::asPlatformAdmin(static fn (): ?Location => Location::withoutTenantScope()->find($appointment->location_id));
    }
}
