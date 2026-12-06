<?php

declare(strict_types=1);

namespace App\Livewire\Patient;

use App\Domain\Clinical\Odontogram\OdontogramFinding;
use App\Domain\Clinical\Odontogram\OdontogramProjector;
use App\Domain\Clinical\Odontogram\OdontogramSnapshot;
use App\Domain\Clinical\Odontogram\OdontogramVisual;
use App\Domain\Clinical\TreatmentPlan\PatientPlanAcceptance;
use App\Domain\Consent\ConsentGrantService;
use App\Domain\Consent\ShareableOrganizations;
use App\Domain\Consent\SharedHistoryReader;
use App\Domain\Scheduling\AppointmentCannotBeCancelledException;
use App\Domain\Scheduling\PatientPortalAppointments;
use App\Enums\Dentition;
use App\Models\AccessAuditLog;
use App\Models\Appointment;
use App\Models\ConsentGrant;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\Review;
use App\Models\ToothEvent;
use App\Models\User;
use App\Support\Authorization\Purpose;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Pacijentski portal: moji termini, moje saglasnosti (sa opozivom) i pregled ko je pristupao
 * mojim podacima.
 *
 * SVE CITANJE IDE `withoutTenantScope()` I FILTRIRA SE PO `patient_identity_id` PRIJAVLJENOG
 * PACIJENTA. To nije zaobilazenje izolacije nego njena druga strana: pacijent je GLOBALNI
 * identitet koji se lijeci u vise ordinacija (`patient_identities`, ADR o vlasnistvu kartona),
 * pa tenant scope — koji sluzi osoblju JEDNE ordinacije — ovdje nema sta da radi. Granicu cuva
 * to sto se `patientIdentityId()` izvodi ISKLJUCIVO iz prijavljenog korisnika, nikad iz
 * parametra zahtjeva; pacijent tako strukturno ne moze traziti tudji red.
 *
 * Klinicki sadrzaj se OVDJE NE PRIKAZUJE (nalazi, biljeske, dijagnoze) — portal pokazuje
 * metapodatke termina, saglasnosti i revizijski trag. Uvid u sam karton ide kroz izvoz
 * (PatientExportService), koji sam sebe auditira.
 */
#[Layout('components.layouts.public')]
class PatientPortal extends Component
{
    public string $tab = 'appointments';

    public ?string $notice = null;

    /** Forma "Podijeli karton" (consent_grant prema izabranoj ordinaciji). */
    public string $shareOrganizationId = '';

    /** @var list<string> */
    public array $shareScopes = ['allergies', 'medications', 'dental_history'];

    public string $shareDuration = '90';

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['appointments', 'teeth', 'consents', 'access'], true) ? $tab : 'appointments';
        $this->notice = null;
    }

    /**
     * Opoziv saglasnosti. Provjera vlasnistva je OBAVEZNA i ide prije servisa: bez nje bi
     * pacijent mogao opozvati tudju saglasnost pogadjanjem UUID-a (Livewire prima ID sa klijenta).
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
            // Namjerno ista poruka kao za uspjeh bi bila pogresna (pacijent bi mislio da je
            // opozvao nesto); ali ni "ne postoji" ne otkriva nista jer je filter po vlasnistvu.
            $this->notice = __('ui.portal_consent_not_found');

            return;
        }

        app(ConsentGrantService::class)->revoke($grant);
        $this->notice = __('ui.portal_consent_revoked');
    }

    /**
     * Otkaz termina do roka lokacije (spec 002 PX-07). Vlasnistvo provjerava servis (filter po
     * pacijentu prijavljenog korisnika), pa tudji UUID daje istu poruku kao nepostojeci.
     */
    /**
     * Pacijent sam daje saglasnost ordinaciji da vidi njegovu istoriju iz ordinacija u kojima se
     * vec lijecio ("svi moji izvori"). Kategorije bira pacijent; trajanje je ograniceno ili do
     * opoziva. Grant pise ISKLJUCIVO ConsentGrantService (sa auditom).
     */
    public function shareChart(): void
    {
        $patientId = $this->patientIdentityId();
        $patient = $patientId !== null ? PatientIdentity::query()->find($patientId) : null;

        if (! $patient instanceof PatientIdentity) {
            return;
        }

        $scopes = array_values(array_intersect($this->shareScopes, SharedHistoryReader::SCOPES));
        $recipient = $this->shareOrganizationId;

        if ($scopes === [] || ! array_key_exists($recipient, $this->shareOptions($patient->id))) {
            $this->notice = __('ui.portal_share_invalid');

            return;
        }

        $days = match ($this->shareDuration) {
            '30' => 30,
            '90' => 90,
            '365' => 365,
            default => null,
        };

        app(ConsentGrantService::class)->grant(
            patient: $patient,
            recipientOrganizationId: $recipient,
            sourceOrganizationIds: [],
            scopes: $scopes,
            purpose: Purpose::Treatment->value,
            noticeVersion: 'portal-share-v1',
            validUntil: $days === null ? null : CarbonImmutable::now()->addDays($days),
        );

        $this->shareOrganizationId = '';
        $this->notice = __('ui.portal_share_done');
    }

    /**
     * Ordinacije kojima pacijent moze dati pristup: one koje su javno u imeniku i one sa kojima
     * vec ima odnos. Nikad slobodan unos ID-a (forma se ne moze iskoristiti za pogadjanje).
     *
     * @return array<string, string>
     */
    private function shareOptions(string $patientId): array
    {
        return app(ShareableOrganizations::class)->forPatient($patientId);
    }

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

    public function acceptPlan(string $planId): void
    {
        $patientId = $this->patientIdentityId();
        $patient = $patientId !== null ? PatientIdentity::query()->find($patientId) : null;

        if (! $patient instanceof PatientIdentity) {
            return;
        }

        try {
            app(PatientPlanAcceptance::class)->accept($patient, $planId);
            $this->notice = __('ui.portal_plan_accepted');
        } catch (\RuntimeException) {
            $this->notice = __('ui.portal_plan_not_found');
        }
    }

    public function render(): View
    {
        $patientId = $this->patientIdentityId();

        return view('livewire.patient.portal', [
            'hasPatientRecord' => $patientId !== null,
            'appointments' => $patientId === null ? [] : $this->appointments($patientId),
            'consents' => $patientId === null ? [] : $this->consents($patientId),
            'shareOptions' => $patientId !== null && $this->tab === 'consents' ? $this->shareOptions($patientId) : [],
            'accessLog' => $patientId === null ? [] : $this->accessLog($patientId),
            'teeth' => $patientId !== null && $this->tab === 'teeth' ? $this->teeth($patientId) : null,
            'plans' => $patientId !== null && $this->tab === 'teeth' && ($p = PatientIdentity::query()->find($patientId)) instanceof PatientIdentity ? app(PatientPlanAcceptance::class)->proposed($p) : [],
            'reviewedIds' => $patientId === null ? [] : array_values(array_filter(Review::withoutTenantScope()->where('patient_identity_id', $patientId)->pluck('appointment_id')->all(), 'is_string')),
        ]);
    }

    /**
     * Globalni identitet pacijenta iz PRIJAVLJENOG korisnika. Null znaci da je prijavljen nalog
     * osoblja (ista `users` tabela) — portal tada ne pokazuje nista, umjesto da pogadja.
     */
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

        return array_values(Appointment::withoutTenantScope()
            ->with(['location' => $withoutTenant, 'organization', 'service' => $withoutTenant])
            ->where('patient_identity_id', $patientId)
            ->orderByRaw('lower(slot) desc')
            ->limit(50)
            ->get()
            ->all());
    }

    /**
     * "Moji zubi" (odontogram v2): stanje zuba i istorija zahvata iz SVIH ordinacija sa kojima
     * pacijent ima odnos. Citanje ide po ordinaciji, uz postavljenu RLS varijablu i kontekst
     * ordinacije, pa izolacija tenanta vazi i ovdje; uvid u vlastite podatke je pravo pacijenta.
     *
     * @return array{visual: list<array<string, mixed>>, history: list<array{date: string, tooth: string, label: string, status: string, practice: string}>}
     */
    private function teeth(string $patientId): array
    {
        $entries = [];
        $history = [];
        $orgIds = PracticeRelationship::withoutTenantScope()->where('patient_identity_id', $patientId)->where('status', 'active')->pluck('organization_id')->all();

        foreach ($orgIds as $orgId) {
            if (! is_string($orgId)) {
                continue;
            }

            DB::transaction(function () use ($orgId, $patientId, &$entries, &$history): void {
                app(SetsPostgresTenantVariable::class)->set($orgId);
                app(TenantContext::class)->runFor($orgId, function () use ($orgId, $patientId, &$entries, &$history): void {
                    $entries = [...$entries, ...app(OdontogramProjector::class)->project($patientId, $orgId)->entries()];
                    $practice = Organization::query()->find($orgId)->public_name ?? '';

                    foreach (ToothEvent::query()->where('patient_identity_id', $patientId)->orderByDesc('effective_at')->limit(30)->get() as $event) {
                        $finding = is_string($event->clinical_code) ? OdontogramFinding::tryFrom($event->clinical_code) : null;
                        $history[] = [
                            'at' => $event->effective_at->getTimestamp(),
                            'date' => $event->effective_at->format('d.m.Y.'),
                            'tooth' => $event->tooth_code,
                            'label' => ($finding?->label() ?? (string) $event->clinical_code).($event->surfaces !== [] ? ' · '.implode('', $event->surfaces) : ''),
                            'status' => is_string($event->payload['status'] ?? null) ? $event->payload['status'] : '',
                            'practice' => $practice,
                        ];
                    }
                });
            });
        }

        usort($history, fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return [
            'visual' => OdontogramVisual::build(new OdontogramSnapshot($entries), Dentition::Permanent),
            'history' => array_map(fn (array $h): array => [
                'date' => $h['date'],
                'tooth' => $h['tooth'],
                'label' => $h['label'],
                'status' => $h['status'],
                'practice' => $h['practice'],
            ], array_slice($history, 0, 40)),
        ];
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
     * Revizijski trag pristupa MOJIM podacima — ustavna obaveza da pacijent moze vidjeti ko mu
     * je gledao karton (Ustav §4, docs/security/SECURITY-PRIVACY.md).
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
