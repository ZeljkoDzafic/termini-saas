<?php

declare(strict_types=1);

namespace App\Livewire\Patient;

use App\Domain\Billing\PatientFinanceReader;
use App\Domain\Consent\ConsentGrantService;
use App\Domain\Notifications\Marketing\MarketingConsentService;
use App\Domain\Notifications\Marketing\PatientMarketingConsentService;
use App\Domain\Privacy\AccountDeletionBlockedException;
use App\Domain\Privacy\AccountDeletionService;
use App\Domain\Scheduling\AppointmentCannotBeCancelledException;
use App\Domain\Scheduling\PatientPortalAppointments;
use App\Models\AccessAuditLog;
use App\Models\Appointment;
use App\Models\ConsentGrant;
use App\Models\PatientIdentity;
use App\Models\Review;
use App\Models\User;
use App\Support\Tenancy\CrossTenantAccess;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Pacijentski portal: moji termini, moje saglasnosti (sa opozivom) i pregled ko je pristupao
 * mojim podacima.
 *
 * SVE CITANJE IDE `withoutTenantScope()` I FILTRIRA SE PO `patient_identity_id` PRIJAVLJENOG
 * KLIJENTA. To nije zaobilazenje izolacije nego njena druga strana: klijent je GLOBALNI identitet
 * koji koristi usluge u vise biznisa (`patient_identities`),
 * pa tenant scope — koji sluzi osoblju JEDNOG biznisa — ovdje nema sta da radi. Granicu cuva
 * to sto se `patientIdentityId()` izvodi ISKLJUCIVO iz prijavljenog korisnika, nikad iz
 * parametra zahtjeva; klijent tako strukturno ne moze traziti tudji red.
 *
 * Klinicki sadrzaj se OVDJE NE PRIKAZUJE (nalazi, biljeske, dijagnoze) — portal pokazuje
 * metapodatke termina, saglasnosti i trag pristupa. Uvid u historiju ide kroz izvoz
 * (PatientExportService), koji sam sebe auditira.
 */
#[Layout('components.layouts.public')]
class PatientPortal extends Component
{
    public string $tab = 'appointments';

    public ?string $notice = null;

    /** Potvrda brisanja naloga: klijent upisuje frazu AccountDeletionService::CONFIRMATION_PHRASE. */
    public string $deleteConfirmation = '';

    public ?string $deleteError = null;

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['appointments', 'packages', 'consents', 'messages', 'access', 'privacy'], true) ? $tab : 'appointments';
        $this->notice = null;
    }

    /**
     * Opoziv saglasnosti. Provjera vlasnistva je OBAVEZNA i ide prije servisa: bez nje bi
     * klijent mogao opozvati tudju saglasnost pogadjanjem UUID-a (Livewire prima ID sa klijenta).
     */
    public function revokeConsent(string $consentId): void
    {
        $patientId = $this->patientIdentityId();

        if ($patientId === null) {
            return;
        }

        /** @var ConsentGrant|null $grant */
        $grant = ConsentGrant::query()
            ->where('id', $consentId)
            ->where('patient_identity_id', $patientId)
            ->first();

        if ($grant === null) {
            // Namjerno ista poruka kao za uspjeh bi bila pogresna (klijent bi mislio da je
            // opozvao nesto); ali ni "ne postoji" ne otkriva nista jer je filter po vlasnistvu.
            $this->notice = __('ui.portal_consent_not_found');

            return;
        }

        app(ConsentGrantService::class)->revoke($grant);
        $this->notice = __('ui.portal_consent_revoked');
    }

    /**
     * Klijent sam daje marketinski pristanak biznisu (namjena: rodjendan / ponovni termin). Odnos sa biznisom
     * i vlasnistvo reda provjerava servis i baza (politike `patient_own_*`), ne parametar iz zahtjeva.
     */
    public function grantMarketing(string $organizationId, string $purpose): void
    {
        $patient = $this->patient();

        if (! $patient instanceof PatientIdentity || ! array_key_exists($purpose, MarketingConsentService::NOTICE_VERSIONS)) {
            return;
        }

        $changed = app(PatientMarketingConsentService::class)->grant($patient, $organizationId, $purpose);
        $this->notice = $changed ? __('portal_self.marketing_granted') : __('portal_self.marketing_unchanged');
    }

    public function revokeMarketing(string $organizationId, string $purpose): void
    {
        $patient = $this->patient();

        if (! $patient instanceof PatientIdentity || ! array_key_exists($purpose, MarketingConsentService::NOTICE_VERSIONS)) {
            return;
        }

        $changed = app(PatientMarketingConsentService::class)->revoke($patient, $organizationId, $purpose);
        $this->notice = $changed ? __('portal_self.marketing_revoked') : __('portal_self.marketing_unchanged');
    }

    /**
     * Otkaz termina do roka lokacije (spec 002 PX-07). Vlasnistvo provjerava servis (filter po
     * klijentu prijavljenog korisnika), pa tudji UUID daje istu poruku kao nepostojeci.
     */
    public function cancelAppointment(string $appointmentId): void
    {
        $patientId = $this->patientIdentityId();
        $patient = $patientId !== null ? PatientIdentity::query()->find($patientId) : null;

        if (! $patient instanceof PatientIdentity) {
            return;
        }

        try {
            app(PatientPortalAppointments::class)->cancel($patient, $appointmentId);
            $this->notice = __('ui.portal_appointment_cancelled');
        } catch (AppointmentCannotBeCancelledException) {
            $this->notice = __('ui.portal_appointment_cancel_late');
        }
    }

    /**
     * Zahtjev za brisanje naloga iz portala: zakazuje brisanje uz grace period (otkazivo), ne brise odmah.
     */
    public function requestDeletion(): void
    {
        $user = Auth::user();
        $this->deleteError = null;

        if (! $user instanceof User) {
            return;
        }

        if (trim($this->deleteConfirmation) !== AccountDeletionService::CONFIRMATION_PHRASE) {
            $this->deleteError = __('privacy.portal_delete_wrong_phrase', ['phrase' => AccountDeletionService::CONFIRMATION_PHRASE]);

            return;
        }

        try {
            $request = app(AccountDeletionService::class)->scheduleForUser($user, 'portal');
        } catch (AccountDeletionBlockedException $blocked) {
            $this->deleteError = __('privacy.blocked_'.$blocked->reason);

            return;
        }

        $this->deleteConfirmation = '';
        $this->notice = __('privacy.portal_delete_scheduled', ['date' => $request->scheduled_for?->timezone(config()->string('app.display_timezone', 'UTC'))->format('d.m.Y.')]);
    }

    public function cancelDeletion(): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $open = app(AccountDeletionService::class)->open($user);

        if ($open !== null && app(AccountDeletionService::class)->cancel($open->id)) {
            $this->notice = __('privacy.portal_delete_cancelled');
        }
    }

    public function render(): View
    {
        $patientId = $this->patientIdentityId();
        $patient = $patientId !== null ? PatientIdentity::query()->find($patientId) : null;

        $reviewedIds = $patientId === null ? [] : CrossTenantAccess::forPatient($patientId, static fn (): array => array_values(array_filter(Review::withoutTenantScope()->where('patient_identity_id', $patientId)->pluck('appointment_id')->all(), 'is_string')));

        return view('livewire.patient.portal', [
            'hasPatientRecord' => $patientId !== null,
            'appointments' => $patientId === null ? [] : $this->appointments($patientId),
            'consents' => $patientId === null ? [] : $this->consents($patientId),
            'accessLog' => $patientId === null ? [] : $this->accessLog($patientId),
            'reviewedIds' => $reviewedIds,
            'marketing' => $patient instanceof PatientIdentity && $this->tab === 'messages' ? app(PatientMarketingConsentService::class)->overview($patient) : [],
            'packages' => $patient instanceof PatientIdentity && $this->tab === 'packages' ? app(PatientFinanceReader::class)->packages($patient) : [],
            'deposits' => $patient instanceof PatientIdentity && $this->tab === 'packages' ? app(PatientFinanceReader::class)->deposits($patient) : [],
            'pendingDeletion' => Auth::user() instanceof User ? app(AccountDeletionService::class)->open(Auth::user()) : null,
        ]);
    }

    /**
     * Globalni identitet klijenta iz PRIJAVLJENOG korisnika. Null znaci da je prijavljen nalog
     * osoblja (ista `users` tabela) — portal tada ne pokazuje nista, umjesto da pogadja.
     */
    private function patient(): ?PatientIdentity
    {
        $id = $this->patientIdentityId();

        return $id === null ? null : PatientIdentity::query()->find($id);
    }

    private function patientIdentityId(): ?string
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return null;
        }

        /** @var PatientIdentity|null $identity */
        $identity = PatientIdentity::query()->where('user_id', $user->id)->first();

        return $identity?->id;
    }

    /**
     * @return list<Appointment>
     */
    private function appointments(string $patientId): array
    {
        $withoutTenant = static function (Relation $query): void {
            $query->withoutGlobalScope('tenant');
        };

        return CrossTenantAccess::forPatient($patientId, static fn (): array => array_values(Appointment::withoutTenantScope()
            ->with(['location' => $withoutTenant, 'organization', 'service' => $withoutTenant])
            ->where('patient_identity_id', $patientId)
            ->orderByRaw('lower(slot) desc')
            ->limit(50)
            ->get()
            ->all()));
    }

    /**
     * @return list<ConsentGrant>
     */
    private function consents(string $patientId): array
    {
        return array_values(ConsentGrant::query()
            ->with('recipientOrganization')
            ->where('patient_identity_id', $patientId)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->all());
    }

    /**
     * Trag pristupa MOJIM podacima — klijent moze vidjeti ko mu
     * je pristupao podacima.
     *
     * @return list<AccessAuditLog>
     */
    private function accessLog(string $patientId): array
    {
        return array_values(AccessAuditLog::query()
            ->with('actingOrganization')
            ->where('patient_identity_id', $patientId)
            ->orderByDesc('occurred_at')
            ->limit(100)
            ->get()
            ->all());
    }
}
