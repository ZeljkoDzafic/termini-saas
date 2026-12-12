<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Domain\Billing\Deposits\DepositNotPayableException;
use App\Domain\Crm\OnlineBookingBlockedException;
use App\Domain\Scheduling\PublicBookingService;
use App\Domain\Tables\GuestContact;
use App\Domain\Tables\TableAvailability;
use App\Domain\Tables\TableConfig;
use App\Domain\Tables\TableNotAvailableException;
use App\Domain\Tables\TableReservationLinks;
use App\Domain\Tables\TableReservationService;
use App\Domain\Tables\TableRuleException;
use App\Domain\Tables\TableWaitlistService;
use App\Enums\AppointmentStatus;
use App\Filament\Practice\Support\BillingPresenter;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Tenancy\RunsInTenant;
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
 * Javna rezervacija stola (spec 006): broj gostiju, dan, vrijeme, napomena (alergije, povod) i kontakt. Kad je za dan sve puno nudi listu cekanja.
 * Prije potvrde vidi se samo agregirana sloboda (vremena), nikad koji sto ni ko sjedi gdje.
 */
#[Layout('components.layouts.public')]
class TableBooking extends Component
{
    private const int DAYS_AHEAD = 14;

    #[Locked]
    public string $slug = '';

    public int $party = 2;

    public ?string $date = null;

    /** ISO pocetak (UTC) izabranog termina iz ponude. */
    public ?string $slot = null;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $notes = '';

    public string $occasion = '';

    public bool $privacy = false;

    /** Gost pristaje da se podaci povezu sa ranijim posjetama (samo kad lokacija ima ukljuceno spajanje gostiju). */
    public bool $linkHistory = false;

    /** Honeypot: ljudi ga ne vide, botovi ga popune. */
    public string $website = '';

    public string $waitFrom = '18:00';

    public string $waitTo = '21:00';

    public ?string $error = null;

    public bool $waitlisted = false;

    /**
     * @var array{status: string, time: string, party: int, manage_url: string|null, deposit?: array{method: string, url: string, fields: array<string, string>, amount: string, until: string, hours: int}}|null
     */
    public ?array $done = null;

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $location = $this->location();
        $this->date = CarbonImmutable::now($location->timezone)->toDateString();

        $day = request()->query('datum');
        $party = request()->query('osoba');
        $slot = request()->query('termin');

        if (is_string($day) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1) {
            $this->date = $day;
        }

        if (is_string($party) && ctype_digit($party)) {
            $this->party = max(1, min(100, (int) $party));
        }

        if (is_string($slot) && preg_match('/^[0-9T:+\-.Z]{20,35}$/', $slot) === 1) {
            $this->slot = $slot;
        }
    }

    public function chooseDate(string $date): void
    {
        $this->date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : $this->date;
        $this->slot = null;
        $this->error = null;
        $this->waitlisted = false;
    }

    public function updatedParty(): void
    {
        $this->party = max(1, min(100, $this->party));
        $this->slot = null;
        $this->error = null;
        $this->waitlisted = false;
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
        $start = $this->selectedStart();

        if (! $start instanceof CarbonImmutable) {
            $this->error = __('tables.public.slot_taken');

            return;
        }

        $patient = $this->patient();

        if (! $patient instanceof PatientIdentity) {
            if ($this->website !== '') {
                return;
            }

            $this->validate($this->guestRules(true));
        } else {
            $this->validate($this->guestRules(false));
        }

        $key = 'table-booking|'.($patient->id ?? request()->ip() ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, $patient instanceof PatientIdentity ? 10 : 5)) {
            $this->error = __('tables.public.too_many');

            return;
        }

        RateLimiter::hit($key, 3600);

        $user = Auth::user();
        $email = trim($this->email) !== '' ? trim($this->email) : ($user instanceof User ? (string) $user->email : null);
        $guest = new GuestContact($patient instanceof PatientIdentity ? '' : trim($this->name), $patient instanceof PatientIdentity ? '' : trim($this->phone), $email, app()->getLocale(), $this->linkHistory);

        try {
            $booking = RunsInTenant::run($location->organization_id, fn () => app(TableReservationService::class)->book(
                $location,
                $start,
                $this->party,
                $guest,
                'online',
                trim($this->notes) !== '' ? $this->notes : null,
                $this->occasion !== '' ? $this->occasion : null,
                null,
                $patient,
            ));
        } catch (OnlineBookingBlockedException) {
            $this->error = __('tables.public.blocked');

            return;
        } catch (TableNotAvailableException) {
            $this->slot = null;
            $this->error = __('tables.public.slot_taken');

            return;
        } catch (TableRuleException) {
            $this->slot = null;
            $this->error = __('tables.public.unavailable');

            return;
        } catch (Throwable $e) {
            report($e);
            $this->error = __('tables.public.slot_taken');

            return;
        }

        $appointment = $booking->appointment;

        $this->done = [
            'status' => $booking->awaitsDeposit() ? AppointmentStatus::Held->value : $appointment->status->value,
            'time' => $start->setTimezone($location->timezone)->translatedFormat('l, d.m.Y. \u H:i'),
            'party' => $this->party,
            'manage_url' => TableReservationLinks::manageUrl($appointment),
        ];

        if ($booking->awaitsDeposit() && $appointment->patient_identity_id !== null) {
            $this->startDepositPayment($appointment, $location);
        }
    }

    public function joinWaitlist(): void
    {
        $this->error = null;
        $location = $this->location();

        if ($this->website !== '' || $this->date === null) {
            return;
        }

        $this->validate([
            ...$this->guestRules(! $this->patient() instanceof PatientIdentity),
            'waitFrom' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'waitTo' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ]);

        $key = 'table-waitlist|'.(request()->ip() ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->error = __('tables.public.too_many');

            return;
        }

        RateLimiter::hit($key, 3600);
        $user = Auth::user();

        try {
            RunsInTenant::run($location->organization_id, fn () => app(TableWaitlistService::class)->join(
                $location,
                new GuestContact(trim($this->name), trim($this->phone), trim($this->email) !== '' ? trim($this->email) : ($user instanceof User ? (string) $user->email : null), app()->getLocale()),
                $this->date,
                $this->party,
                $this->waitFrom,
                $this->waitTo,
            ));
        } catch (TableRuleException) {
            $this->error = __('tables.public.waitlist_off');

            return;
        }

        $this->waitlisted = true;
    }

    private function startDepositPayment(Appointment $appointment, Location $location): void
    {
        $booking = app(PublicBookingService::class);
        $patient = $appointment->patient_identity_id !== null ? PatientIdentity::query()->find($appointment->patient_identity_id) : null;

        try {
            if (! $patient instanceof PatientIdentity) {
                throw new DepositNotPayableException('no patient');
            }

            $checkout = $booking->depositCheckout($appointment, $patient, trim($this->email) !== '' ? trim($this->email) : Auth::user()?->email);
        } catch (Throwable $e) {
            if (! $e instanceof DepositNotPayableException) {
                report($e);
            }

            // Bez uplate nema potvrde: sto se odmah oslobadja da ne ostane zauzet.
            if ($patient instanceof PatientIdentity) {
                $booking->releaseDeposit($appointment, $patient);
            }

            $this->done = null;
            $this->slot = null;
            $this->error = __('tables.public.unavailable');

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
        $today = CarbonImmutable::now($location->timezone)->startOfDay();
        $state = RunsInTenant::run($location->organization_id, function () use ($location): array {
            $settings = TableConfig::settings($location);
            $times = [];

            if ($this->date !== null && $this->party >= 1 && $this->party <= $settings->max_party_size) {
                foreach (app(TableAvailability::class)->slots($location, $this->date, $this->party) as $slot) {
                    $times[] = ['key' => $slot->start->toIso8601String(), 'label' => $slot->start->setTimezone($location->timezone)->format('H:i')];
                }
            }

            return ['settings' => $settings, 'times' => $times];
        });
        $settings = $state['settings'];
        $days = [];

        for ($i = 0; $i < min(self::DAYS_AHEAD, $settings->max_advance_days + 1); $i++) {
            $days[] = $today->addDays($i);
        }

        $deposit = $settings->deposit_enabled && $settings->deposit_per_person !== null
            ? ['min_party' => $settings->deposit_min_party, 'per_person' => BillingPresenter::money((string) $settings->deposit_per_person, 'BAM')]
            : null;

        /** @var View $view */
        $view = view('livewire.public.table-booking', [
            'location' => $location,
            'days' => $days,
            'times' => $state['times'],
            'maxParty' => $settings->max_party_size,
            'waitlistEnabled' => $settings->waitlist_enabled,
            'autoConfirm' => $settings->auto_confirm,
            'guestMatching' => $settings->guest_matching_enabled,
            'deposit' => $deposit,
            'patient' => $this->patient(),
            'selected' => $this->selectedStart()?->setTimezone($location->timezone),
            'occasions' => TableConfig::OCCASIONS,
        ]);

        $titled = $view->title(__('tables.public.title').' · '.$location->name);

        return $titled instanceof View ? $titled : $view;
    }

    /**
     * @return array<string, list<string>>
     */
    private function guestRules(bool $guest): array
    {
        $rules = [
            'party' => ['required', 'integer', 'min:1', 'max:100'],
            'email' => ['nullable', 'email:rfc', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
            'occasion' => ['nullable', 'in:'.implode(',', TableConfig::OCCASIONS)],
        ];

        if ($guest) {
            $rules['name'] = ['required', 'string', 'min:3', 'max:120'];
            $rules['phone'] = ['required', 'string', 'regex:/^\+?[0-9 ()\/-]{6,20}$/'];
            $rules['privacy'] = ['accepted'];
        }

        return $rules;
    }

    private function location(): Location
    {
        $location = Location::withoutTenantScope()->where('public_slug', $this->slug)->where('public_listed', true)->where('table_booking_enabled', true)->first();

        if (! $location instanceof Location) {
            throw new NotFoundHttpException;
        }

        return $location;
    }

    private function selectedStart(): ?CarbonImmutable
    {
        if ($this->slot === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($this->slot)->utc();
        } catch (Throwable) {
            return null;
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
