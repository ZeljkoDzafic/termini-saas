<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Pages;

use App\Domain\Clinical\Odontogram\FdiToothCode;
use App\Domain\Clinical\Odontogram\OdontogramChartViewModel;
use App\Domain\Clinical\Odontogram\OdontogramFinding;
use App\Domain\Clinical\Odontogram\OdontogramProjector;
use App\Domain\Clinical\Odontogram\OdontogramSnapshot;
use App\Domain\Clinical\Odontogram\OdontogramVisual;
use App\Domain\Clinical\Odontogram\ToothChartEntry;
use App\Domain\Clinical\Odontogram\ToothEventRecorder;
use App\Domain\Clinical\Odontogram\ToothEventStatus;
use App\Domain\Clinical\Odontogram\ToothScope;
use App\Domain\Clinical\Odontogram\ToothSurface;
use App\Domain\Identity\OwnerAsDentistService;
use App\Enums\Dentition;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Organization;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\Provider;
use App\Models\ToothEvent;
use App\Models\User;
use App\Support\Authorization\AccessEvaluator;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * T205 — prikazni sloj iznad OdontogramProjector/OdontogramSnapshot (servisni sloj je vec gotov
 * i testiran, tests/Feature/Clinical/OdontogramTest.php, 6 testova). ADR-0004: 2D SVG chart, ne
 * 3D model — ova stranica samo veze projekciju za jednog pacijenta uz "prikaz na dan" (asOf) i
 * denticiju za <x-odontogram.chart> Blade komponentu.
 *
 * Namjerno nasljedjuje golu Filament\Resources\Pages\Page (NE ViewRecord): ViewRecord gradi
 * formu/infolist iznad atributa MODELA, a ovdje nema forme — cijeli sadrzaj je racunata
 * projekcija tooth_events, ne polja OrganizationPatientRecord reda. `$record` i njegova
 * autorizacija se zato postavljaju rucno u mount(), istim obrascem kao
 * Filament\Resources\Pages\Concerns\InteractsWithRecord (koji ViewRecord koristi), samo bez
 * forme koju taj trait pretpostavlja.
 *
 * Autorizacija (task zahtjev 4, provjereno testom
 * tests/Feature/Filament/PracticeViewOdontogramPageTest.php::test_cross_tenant_user_is_denied_access):
 * dva nezavisna sloja, oba automatski iz OrganizationPatientRecordResource:
 *   1. Page-level: Filament\Resources\Pages\Concerns\CanAuthorizeResourceAccess (naslijedjeno,
 *      automatski se izvrsava kroz Livewire mount/hydrate hook) zove
 *      OrganizationPatientRecordResource::canAccess() -> Policy::viewAny().
 *   2. Record-level: mount() ispod eksplicitno zove
 *      OrganizationPatientRecordResource::canView($this->record) -> Policy::view($record), STO
 *      JE ISTO pravilo koje bi primijenio bilo koji drugi resource sub-page (ViewRecord/EditRecord)
 *      — nema posebnog/slabijeg pravila za odontogram.
 * Osim toga, OrganizationPatientRecord::BelongsToTenant global scope vec sakriva tudje redove
 * PRIJE nego autorizacija uopste dodje na red (resolveRecordRouteBinding za tudju organizaciju
 * vraca null -> 404) — dvostruka odbrana, ne zamjena jedno za drugo (AGENTS.md pravilo 2).
 *
 * `getPages()` OVE stranice namjerno NIJE registrovan u OrganizationPatientRecordResource (taj
 * fajl gradi paralelan agent, vidi njegovu napomenu iznad `getPages()`) — integraciju radi
 * covjek rucno, vidi finalni izvjestaj za tacnu liniju/rutu.
 */
class ViewOdontogram extends Page
{
    protected static string $resource = OrganizationPatientRecordResource::class;

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.practice.resources.organization-patient-records.pages.view-odontogram';

    /**
     * Livewire prije mount() pokusa upisati sirovi route parametar ('record', string) direktno u
     * javno svojstvo istog imena (Features\SupportNestingComponents) — otud unija tipa, isti
     * razlog zasto Filament\Resources\Pages\Concerns\InteractsWithRecord::$record koristi
     * `Model | int | string | null`, ne cist Model tip. getRecord() ispod je jedini nacin na
     * koji ostatak klase pristupa OVOM svojstvu, i uvijek vraca razrijesen model (post-mount).
     */
    #[Locked]
    public Model|string|null $record = null;

    /**
     * "Prikaz na dan" iz date pickera; null = trenutno stanje (OdontogramProjector::project sa
     * asOf=null, vidi njegov dockblock pravilo 2 — iskljucuje 'corrected' samo kad se gleda
     * trenutno stanje). String (ne CarbonImmutable) jer wire:model.live puni HTML
     * <input type="date">, koji salje ISO datum kao string.
     */
    public ?string $asOf = null;

    public string $dentition = Dentition::Permanent->value;

    /**
     * Racuna se JEDNOM u mount() iz TRENUTNE (asOf=null) projekcije — da li pacijent IKAD ima
     * mlijecni zub u kartonu, bez obzira sta "asOf" picker trenutno prikazuje. Task zahtjev:
     * "dentition toggle ... ako pacijent ima ikakve mlijecne dogadjaje", ne "ako ih ima BAS na
     * odabrani datum" — inace bi toggle sam nestajao/pojavljivao se dok korisnik pomjera datum,
     * sto je zbunjujuce UX ponasanje za nesto sto opisuje pacijenta, ne trenutak u vremenu.
     */
    public bool $showDentitionToggle = false;

    public function mount(string $record): void
    {
        $resolved = OrganizationPatientRecordResource::resolveRecordRouteBinding($record);

        if (! $resolved instanceof OrganizationPatientRecord) {
            abort(404);
        }

        abort_unless(OrganizationPatientRecordResource::canView($resolved), 403);

        // DRUGA, KLINICKA KAPIJA (interni security review, 2026-08-04). `canView` iznad provjerava
        // OrganizationPatientRecordPolicy, koja trazi samo Permission::PatientRead sa
        // RecordScope::Administrative — jer je sam karton administrativan red. ALI sadrzaj OVE
        // stranice nije taj red: snapshot() projektuje `tooth_events`, za koje ToothEventPolicy
        // zahtijeva Permission::ClinicalRead. Bez ove provjere je uloga sa PatientRead ali BEZ
        // ClinicalRead (npr. reception) mogla otvoriti kompletnu klinicku istoriju po zubu, uz
        // `asOf` picker koji dozvoljava obilazak cijele vremenske linije kartona.
        abort_unless($this->mayReadClinicalHistory($resolved), 403);

        $this->record = $resolved;

        $this->showDentitionToggle = $this->hasAnyPrimaryDentitionEvent();
    }

    /**
     * Isti obrazac kao ClinicalNotesTable "Ispravi" akcija: aktivna organizacija iz TenantContext-a
     * (ne iz reda, da se ne moze zaobici ako kontekst i red razidju), pa formula iz
     * AccessEvaluator-a. Fail-closed na svaki nedostajuci dio.
     */
    private function mayReadClinicalHistory(OrganizationPatientRecord $record): bool
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return false;
        }

        $organizationId = app(TenantContext::class)->id();
        $organization = $organizationId === null ? null : Organization::query()->find($organizationId);

        if (! $organization instanceof Organization) {
            return false;
        }

        $patient = $record->patientIdentity;

        return app(AccessEvaluator::class)->evaluate(
            $user,
            $organization,
            Permission::ClinicalRead,
            Purpose::Treatment,
            Permission::ClinicalRead->defaultScope(),
            $patient instanceof PatientIdentity ? $patient : null,
        )->allowed;
    }

    public function getRecord(): OrganizationPatientRecord
    {
        abort_unless($this->record instanceof OrganizationPatientRecord, 404);

        return $this->record;
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.odontogram.title');
    }

    public function getHeading(): string
    {
        return PracticeLang::t('practice.odontogram.title');
    }

    /** Izabrani zub (FDI) za panel sa istorijom i unosom nalaza. */
    public ?string $selectedTooth = null;

    public string $finding = 'caries';

    /** @var list<string> */
    public array $surfaces = [];

    public string $findingStatus = 'observed';

    public string $note = '';

    public function selectTooth(string $code): void
    {
        try {
            $this->selectedTooth = FdiToothCode::fromString($code)->value();
        } catch (\Throwable) {
            $this->selectedTooth = null;
        }

        $this->surfaces = [];
        $this->note = '';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function visualTeeth(): array
    {
        return OdontogramVisual::build($this->snapshot(), Dentition::from($this->dentition));
    }

    /**
     * Istorija izabranog zuba (najnovije prvo).
     *
     * @return list<array{date: string, label: string, status: string, author: string}>
     */
    public function toothHistory(): array
    {
        if ($this->selectedTooth === null) {
            return [];
        }

        return array_values(ToothEvent::query()
            ->with('authorProvider')
            ->where('patient_identity_id', $this->getRecord()->patient_identity_id)
            ->where('tooth_code', $this->selectedTooth)
            ->orderByDesc('effective_at')
            ->limit(30)
            ->get()
            ->map(function (ToothEvent $event): array {
                $finding = is_string($event->clinical_code) ? OdontogramFinding::tryFrom($event->clinical_code) : null;
                $status = is_string($event->payload['status'] ?? null) ? $event->payload['status'] : '';

                return [
                    'date' => $event->effective_at->format('d.m.Y.'),
                    'label' => ($finding?->label() ?? (string) $event->clinical_code).($event->surfaces !== [] ? ' · '.implode('', $event->surfaces) : ''),
                    'status' => $status,
                    'author' => $event->authorProvider->display_name ?? '',
                ];
            })
            ->all());
    }

    public function canRecord(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('create', ToothEvent::class) && $this->authorProvider() instanceof Provider;
    }

    public function authorProvider(): ?Provider
    {
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null ? OwnerAsDentistService::providerFor($user, $org) : null;
    }

    public function recordFinding(): void
    {
        $finding = OdontogramFinding::tryFrom($this->finding);
        $status = ToothEventStatus::tryFrom($this->findingStatus);
        $provider = $this->authorProvider();
        $user = Auth::user();

        if ($this->selectedTooth === null || ! $finding instanceof OdontogramFinding || ! in_array($status, [ToothEventStatus::Observed, ToothEventStatus::Planned, ToothEventStatus::Completed], true)
            || ! $provider instanceof Provider || ! $user instanceof User || ! $user->can('create', ToothEvent::class)) {
            Notification::make()->title(PracticeLang::t('practice.odontogram.cannot_record'))->danger()->send();

            return;
        }

        $tooth = FdiToothCode::fromString($this->selectedTooth);
        $surfaces = array_values(array_filter(array_map(fn (string $s): ?ToothSurface => ToothSurface::tryFrom($s), $this->surfaces)));
        $scope = $finding->isSurfaceLevel() && $surfaces !== [] ? ToothScope::surfaces($tooth, $surfaces) : ToothScope::tooth($tooth);

        app(ToothEventRecorder::class)->record(
            organizationId: $this->getRecord()->organization_id,
            patientIdentityId: $this->getRecord()->patient_identity_id,
            authorProviderId: $provider->id,
            scope: $scope,
            eventType: $finding->eventType(),
            status: $status,
            clinicalCode: $finding->value,
            extraPayload: trim($this->note) !== '' ? ['note' => trim($this->note)] : [],
        );

        $this->surfaces = [];
        $this->note = '';
        Notification::make()->title(PracticeLang::t('practice.odontogram.recorded'))->success()->send();
    }

    /**
     * @return list<ToothChartEntry>
     */
    public function chartEntries(): array
    {
        return OdontogramChartViewModel::build($this->snapshot(), Dentition::from($this->dentition));
    }

    public function snapshot(): OdontogramSnapshot
    {
        return app(OdontogramProjector::class)->project(
            $this->getRecord()->patient_identity_id,
            $this->getRecord()->organization_id,
            $this->resolvedAsOf(),
        );
    }

    private function resolvedAsOf(): ?CarbonImmutable
    {
        if (blank($this->asOf)) {
            return null;
        }

        return CarbonImmutable::parse($this->asOf)->endOfDay();
    }

    private function hasAnyPrimaryDentitionEvent(): bool
    {
        $currentSnapshot = app(OdontogramProjector::class)->project(
            $this->getRecord()->patient_identity_id,
            $this->getRecord()->organization_id,
        );

        foreach ($currentSnapshot->entries() as $entry) {
            if ($entry->tooth->dentition() === Dentition::Primary) {
                return true;
            }
        }

        return false;
    }
}
