<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Domain\Billing\Deposits\DepositNotPayableException;
use App\Domain\Billing\Deposits\DepositService;
use App\Domain\Billing\Plans\PlanLimitExceededException;
use App\Domain\BookingChannels\BookingAttribution;
use App\Domain\Crm\OnlineBookingBlockedException;
use App\Domain\Marketplace\SlotDiscoveryService;
use App\Domain\Scheduling\GroupSessionFullException;
use App\Domain\Scheduling\PublicBookingService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Enums\AppointmentStatus;
use App\Enums\BookingMode;
use App\Filament\Practice\Support\BillingPresenter;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Online zakazivanje sa javnog profila (spec 002 UX-05 / PX-06): usluga → dan → vrijeme → podaci.
 * Prije prijave se vidi samo agregirana sloboda (vremena), bez imena drugih pacijenata. Hitni
 * kontakt je IZNAD forme (pravilo 8): klijent u bolu ne smije cekati online termin.
 */
#[Layout('components.layouts.public')]
class BookAppointment extends Component
{
    private const int DAYS_AHEAD = 14;

    #[Locked]
    public string $slug = '';

    public ?string $serviceId = null;

    public ?string $variantId = null;

    public ?string $date = null;

    /** "providerId|ISO pocetak" iz javne projekcije slobode. */
    public ?string $slot = null;

    public string $name = '';

    public string $phone = '';

    public bool $privacy = false;

    /** Neobavezan, zaseban pristanak na cestitke i pozive na ponovni termin (nikad unaprijed oznacen). */
    public bool $marketing = false;

    /** Honeypot: ljudi ga ne vide, botovi ga popune. */
    public string $website = '';

    /**
     * Izvor dolaska (kratki link/UTM iz URL-a). Zakljucano: klijent ga ne moze mijenjati iz browsera;
     * vrijednosti su vec ociscene (BookingAttribution::fromQuery).
     *
     * @var array{link?: string, utm?: array<string, string>}
     */
    #[Locked]
    public array $attribution = [];

    public ?string $error = null;

    /** Izabrani grupni termin je popunjen: nudi se lista cekanja (termin ostaje izabran da forma zadrzi ime i telefon). */
    public bool $groupFull = false;

    public bool $waitlisted = false;

    /**
     * `deposit` je ispunjen kad termin ceka uplatu depozita (hostovana forma provajdera).
     *
     * @var array{status: string, time: string, intake_url?: string|null, deposit?: array{method: string, url: string, fields: array<string, string>, amount: string, until: string, hours: int}}|null
     */
    public ?array $done = null;

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $location = $this->location();
        $this->date = CarbonImmutable::now($location->timezone)->toDateString();

        $source = BookingAttribution::fromQuery(request()->query());
        $this->attribution = array_filter(['link' => $source->linkCode, 'utm' => $source->utm === [] ? null : $source->utm]);

        $requested = request()->query('usluga');
        $services = $this->services($location);

        if (is_string($requested) && array_key_exists($requested, $services)) {
            $this->serviceId = $requested;
        } elseif (count($services) === 1) {
            $this->serviceId = (string) array_key_first($services);
        }

        $variant = request()->query('varijanta');

        if ($this->serviceId !== null && is_string($variant) && preg_match('/^[0-9a-f-]{36}$/i', $variant) === 1) {
            $this->variantId = $variant;
        }

        // Widget na sajtu biznisa (PX-19) salje i dan i izabrani termin. Termin se ovdje samo
        // predlaze; da li je jos slobodan provjerava PublicBookingService pri potvrdi.
        $day = request()->query('datum');
        $slot = request()->query('termin');

        if (is_string($day) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1) {
            $this->date = $day;
        }

        if ($this->serviceId !== null && is_string($slot) && preg_match('/^[0-9a-f-]{36}\|[0-9T:+\-]{20,30}$/i', $slot) === 1) {
            $this->slot = $slot;
        }
    }

    public function chooseService(string $id): void
    {
        $this->serviceId = array_key_exists($id, $this->services($this->location())) ? $id : null;
        $this->variantId = null;
        $this->slot = null;
        $this->error = null;
    }

    public function chooseVariant(string $id): void
    {
        $this->variantId = $id;
        $this->slot = null;
        $this->error = null;
    }

    public function chooseDate(string $date): void
    {
        $this->date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : $this->date;
        $this->slot = null;
        $this->error = null;
    }

    public function chooseSlot(string $slot): void
    {
        $this->slot = $slot;
        $this->error = null;
    }

    public function submit(): void
    {
        $this->error = null;
        $location = $this->location();
        $service = $this->serviceId !== null ? PublicBookingService::publicEffectiveService($location, $this->serviceId, $this->variantId) : null;
        [$providerId, $start] = $this->decodedSlot();

        if (! $service instanceof Service || $providerId === null || $start === null) {
            $this->error = __('ui.book_slot_taken');

            return;
        }

        $patient = $this->patient();

        if (! $patient instanceof PatientIdentity) {
            if ($this->website !== '') {
                return;
            }

            $this->validate([
                'name' => ['required', 'string', 'min:3', 'max:120'],
                'phone' => ['required', 'string', 'regex:/^\+?[0-9 ()\/-]{6,20}$/'],
                'privacy' => ['accepted'],
            ]);
        }

        $key = 'public-booking|'.($patient->id ?? request()->ip() ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, $patient instanceof PatientIdentity ? 10 : 4)) {
            $this->error = __('ui.book_too_many');

            return;
        }

        RateLimiter::hit($key, 3600);

        $booking = app(PublicBookingService::class);

        try {
            $source = new BookingAttribution($this->attribution['link'] ?? null, $this->attribution['utm'] ?? []);
            $appointment = $patient instanceof PatientIdentity
                ? $booking->book($location, $service, $start, $providerId, $patient, $source)
                : $booking->requestAsGuest($location, $service, $start, $providerId, trim($this->name), trim($this->phone), $source);
        } catch (OnlineBookingBlockedException) {
            $this->error = __('growth.crm.booking_blocked');

            return;
        } catch (GroupSessionFullException) {
            $this->groupFull = true;
            $this->error = __('service_ext.group_full');

            return;
        } catch (SlotNoLongerAvailableException) {
            $this->slot = null;
            $this->error = __('ui.book_slot_taken');

            return;
        } catch (PlanLimitExceededException) {
            // Kvota termina plana biznisa je puna: neutralna poruka, klijentu ne treba plan biznisa.
            $this->slot = null;
            $this->error = __('ui.book_unavailable');

            return;
        } catch (Throwable $e) {
            report($e);
            $this->error = __('ui.book_slot_taken');

            return;
        }

        if ($this->marketing && $appointment->patient_identity_id !== null) {
            try {
                $booking->recordMarketingConsent($location, $appointment->patient_identity_id);
            } catch (Throwable $e) {
                // Rezervacija je vec uspjela; pristanak se ne gubi tiho, ali ni ne ruši tok.
                report($e);
            }
        }

        $awaitsDeposit = $patient instanceof PatientIdentity && ($appointment->status === AppointmentStatus::Held || $booking->awaitsDeposit($appointment, $patient));

        $this->done = [
            // Mjesto na grupnom terminu koje ceka depozit prikazuje se kao drzano (sesija sama je potvrdjena).
            'status' => $awaitsDeposit ? AppointmentStatus::Held->value : $appointment->status->value,
            'time' => $start->setTimezone($location->timezone)->translatedFormat('l, d.m.Y. \u H:i'),
            'intake_url' => $booking->intakeFormUrl($location),
        ];

        // T-10: usluga sa depozitom ostavlja termin na cekanju do uplate depozita.
        if ($patient instanceof PatientIdentity && $awaitsDeposit) {
            $this->startDepositPayment($booking, $appointment, $patient, $location);
        }
    }

    /**
     * Popunjen grupni termin: klijent (sa nalogom ili gost sa imenom i telefonom) trazi obavijest kad se oslobodi mjesto.
     */
    public function joinWaitlist(): void
    {
        $this->error = null;
        $location = $this->location();
        $service = $this->serviceId !== null ? PublicBookingService::publicEffectiveService($location, $this->serviceId, $this->variantId) : null;
        [, $start] = $this->decodedSlot();

        if (! $service instanceof Service || $start === null || ($service->group_capacity ?? 0) < 2) {
            $this->error = __('ui.book_slot_taken');

            return;
        }

        $patient = $this->patient();

        if (! $patient instanceof PatientIdentity) {
            if ($this->website !== '') {
                return;
            }

            $this->validate([
                'name' => ['required', 'string', 'min:3', 'max:120'],
                'phone' => ['required', 'string', 'regex:/^\+?[0-9 ()\/-]{6,20}$/'],
                'privacy' => ['accepted'],
            ]);
        }

        $key = 'public-waitlist|'.($patient->id ?? request()->ip() ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, 6)) {
            $this->error = __('ui.book_too_many');

            return;
        }

        RateLimiter::hit($key, 3600);

        try {
            app(PublicBookingService::class)->joinGroupWaitlist($location, $service, $start, $patient, trim($this->name), trim($this->phone));
        } catch (OnlineBookingBlockedException) {
            $this->error = __('growth.crm.booking_blocked');

            return;
        } catch (Throwable $e) {
            report($e);
            $this->error = __('ui.book_slot_taken');

            return;
        }

        $this->groupFull = false;
        $this->waitlisted = true;
        $this->slot = null;
    }

    private function startDepositPayment(PublicBookingService $booking, Appointment $appointment, PatientIdentity $patient, Location $location): void
    {
        try {
            $checkout = $booking->depositCheckout($appointment, $patient, Auth::user()?->email);
        } catch (Throwable $e) {
            if (! $e instanceof DepositNotPayableException) {
                report($e);
            }

            // Bez uplate nema potvrde: termin se odmah oslobadja da ne ostane zauzet.
            $booking->releaseDeposit($appointment, $patient);
            $this->done = null;
            $this->slot = null;
            $this->error = __('ui.book_unavailable');

            return;
        }

        if ($checkout === null || $this->done === null) {
            return;
        }

        $this->done['deposit'] = [
            'method' => $checkout->redirect->method,
            'url' => $checkout->redirect->url,
            'fields' => $checkout->redirect->fields,
            'amount' => BillingPresenter::money($checkout->amount, $checkout->currency),
            'until' => $checkout->expiresAt->setTimezone($location->timezone)->format('H:i'),
            'hours' => $checkout->refundNoticeHours,
        ];
    }

    public function render(): View
    {
        $location = $this->location();
        $services = $this->services($location);
        $baseService = $this->serviceId !== null ? PublicBookingService::publicService($location, $this->serviceId) : null;
        $variants = $baseService instanceof Service ? PublicBookingService::publicVariants($location, $baseService) : collect();
        // Usluga sa varijantama nudi vremena tek kad je varijanta izabrana (trajanje zavisi od nje).
        $service = $baseService instanceof Service
            ? PublicBookingService::publicEffectiveService($location, $baseService->id, $this->variantId)
            : null;
        $today = CarbonImmutable::now($location->timezone)->startOfDay();

        $days = [];

        // Ne nudi dane van pravila lokacije (najvise dana unaprijed).
        for ($i = 0; $i < min(self::DAYS_AHEAD, $location->booking_max_advance_days + 1); $i++) {
            $days[] = $today->addDays($i);
        }

        // Login vraca klijenta ovdje (PatientLogin cita url.intended).
        if (! $this->patient() instanceof PatientIdentity) {
            session()->put('url.intended', route('public.book', ['slug' => $this->slug]).($this->serviceId !== null ? '?usluga='.$this->serviceId : ''));
        }

        /** @var View $view */
        $view = view('livewire.public.book-appointment', [
            'location' => $location,
            'services' => $services,
            'service' => $service,
            'variants' => $variants,
            'days' => $days,
            'times' => $service instanceof Service && $this->date !== null ? $this->times($location, $service, $this->date) : [],
            'patient' => $this->patient(),
            'contactPhone' => null,
            'selected' => $this->decodedSlot()[1]?->setTimezone($location->timezone),
        ]);

        // title() je Livewire makro (vraca mixed za staticku analizu), a vraca isti View.
        $titled = $view->title(__('ui.book_title').' · '.$location->name);

        return $titled instanceof View ? $titled : $view;
    }

    private function location(): Location
    {
        $location = Location::withoutTenantScope()->where('public_slug', $this->slug)->where('public_listed', true)->first();

        if (! $location instanceof Location) {
            throw new NotFoundHttpException;
        }

        return $location;
    }

    /**
     * @return array<string, array{name: string, duration: int, request: bool, deposit: string|null}>
     */
    private function services(Location $location): array
    {
        $deposits = app(DepositService::class);

        return Service::withoutTenantScope()
            ->where('organization_id', $location->organization_id)
            ->where('public', true)
            ->where('booking_mode', '!=', BookingMode::StaffOnly->value)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(function (Service $s) use ($deposits, $location): array {
                // Samo `direct` usluge se placaju depozitom odmah; zahtjev potvrdjuje osoblje.
                $requirement = $s->booking_mode === BookingMode::Direct ? $deposits->requirementFor($s, $location) : null;

                return [(string) $s->id => [
                    'name' => $s->name,
                    'duration' => $s->duration_min,
                    'request' => $s->booking_mode !== BookingMode::Direct,
                    'deposit' => $requirement !== null ? BillingPresenter::money($requirement->amount, $requirement->currency) : null,
                ]];
            })
            ->all();
    }

    /**
     * Slobodna vremena dana, jedno po početku (prvi slobodan član tima). Imena člana tima i
     * zauzetost se ne otkrivaju; prikazuje se samo da je vrijeme slobodno.
     *
     * @return list<array{key: string, label: string}>
     */
    private function times(Location $location, Service $service, string $date): array
    {
        try {
            $from = CarbonImmutable::createFromFormat('Y-m-d', $date, $location->timezone);
        } catch (Throwable) {
            return [];
        }

        if (! $from instanceof CarbonImmutable) {
            return [];
        }

        $from = $from->startOfDay();
        // Mreza slotova krece od pocetka prozora, pa se "sada + minimalna najava" zaokruzuje na cetvrt sata
        // (inace bi se nudila vremena kao 14:37).
        $now = CarbonImmutable::now($location->timezone)->addMinutes(max(0, $location->booking_min_notice_minutes));
        $now = $now->setTime($now->hour, (int) (ceil($now->minute / 15) * 15) % 60)->addHours($now->minute > 45 ? 1 : 0)->startOfMinute();
        $from = $from->lessThan($now) ? $now : $from;
        $to = $from->setTimezone($location->timezone)->endOfDay();

        if ($from->greaterThanOrEqualTo($to)) {
            return [];
        }

        $times = [];

        foreach (app(SlotDiscoveryService::class)->publicFreeSlots($location, $service, $from->utc(), $to->utc()) as $slot) {
            $start = CarbonImmutable::parse($slot['starts_at'])->setTimezone($location->timezone);
            $label = $start->format('H:i');

            $times[$label] ??= ['key' => $slot['provider_id'].'|'.$start->utc()->toIso8601String(), 'label' => $label];
        }

        ksort($times);

        return array_values($times);
    }

    /**
     * @return array{0: ?string, 1: ?CarbonImmutable}
     */
    private function decodedSlot(): array
    {
        if ($this->slot === null || ! str_contains($this->slot, '|')) {
            return [null, null];
        }

        [$providerId, $iso] = explode('|', $this->slot, 2);

        try {
            return [$providerId, CarbonImmutable::parse($iso)->utc()];
        } catch (Throwable) {
            return [null, null];
        }
    }

    private function patient(): ?PatientIdentity
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return null;
        }

        $identity = PatientIdentity::query()->where('user_id', $user->id)->first();

        return $identity instanceof PatientIdentity ? $identity : null;
    }
}
