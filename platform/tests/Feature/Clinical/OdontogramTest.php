<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Odontogram\Exceptions\InvalidFdiToothCodeException;
use App\Domain\Clinical\Odontogram\FdiToothCode;
use App\Domain\Clinical\Odontogram\OdontogramProjector;
use App\Domain\Clinical\Odontogram\ToothEventRecorder;
use App\Domain\Clinical\Odontogram\ToothEventStatus;
use App\Domain\Clinical\Odontogram\ToothEventType;
use App\Domain\Clinical\Odontogram\ToothScope;
use App\Enums\Dentition;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\Provider;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * T205 — dokazuje da postojeci (netestirani) odontogram domenski kod stvarno radi:
 * FdiToothCode validacija za obje denticije, OdontogramProjector razlikovanje
 * postojece/planirano/zavrseno/problem (US-04 acceptance, vidi ADR-0004), i istorijski
 * prikaz po effective_at/organization_id preko tooth_events.supersedes_id lanca.
 */
final class OdontogramTest extends TestCase
{
    use DatabaseTransactions;

    private ToothEventRecorder $recorder;

    private OdontogramProjector $projector;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recorder = new ToothEventRecorder;
        $this->projector = new OdontogramProjector;
    }

    public function test_fdi_tooth_code_accepts_valid_permanent_and_primary_codes(): void
    {
        $permanent = FdiToothCode::fromString('18');
        $this->assertSame(Dentition::Permanent, $permanent->dentition());
        $this->assertSame('18', $permanent->value());

        $primary = FdiToothCode::fromString('55');
        $this->assertSame(Dentition::Primary, $primary->dentition());
        $this->assertSame('55', $primary->value());
    }

    public function test_invalid_fdi_tooth_code_throws(): void
    {
        $this->expectException(InvalidFdiToothCodeException::class);

        // 19 ne postoji: stalni kvadrant 1 ima samo pozicije 1-8.
        FdiToothCode::fromString('19');
    }

    public function test_recorder_persists_both_dentition_types_as_tooth_events(): void
    {
        $organization = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        $provider = $this->makeProvider();

        $permanentEvents = $this->recorder->record(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            scope: ToothScope::tooth(FdiToothCode::fromString('18')),
            eventType: ToothEventType::Condition,
            status: ToothEventStatus::Observed,
        );

        $primaryEvents = $this->recorder->record(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            scope: ToothScope::tooth(FdiToothCode::fromString('55')),
            eventType: ToothEventType::Condition,
            status: ToothEventStatus::Observed,
        );

        $this->assertSame(Dentition::Permanent, $permanentEvents[0]->dentition);
        $this->assertSame('18', $permanentEvents[0]->tooth_code);
        $this->assertSame(Dentition::Primary, $primaryEvents[0]->dentition);
        $this->assertSame('55', $primaryEvents[0]->tooth_code);
    }

    /**
     * US-04: "prikaz razlikuje postojeće, planirano, završeno i problem" — vidi mapiranje u
     * OdontogramSnapshot. Zub 22 (Condition + Completed) dokazuje da "problem" NIJE isto sto i
     * "svaki condition dogadjaj": completed condition ide u completed(), ne u problems().
     */
    public function test_projector_distinguishes_existing_planned_completed_and_problem_states(): void
    {
        $organization = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        $provider = $this->makeProvider();

        $this->recordEvent($organization->id, $patient->id, $provider->id, '16', ToothEventType::Material, ToothEventStatus::Observed);
        $this->recordEvent($organization->id, $patient->id, $provider->id, '17', ToothEventType::Procedure, ToothEventStatus::Planned);
        $this->recordEvent($organization->id, $patient->id, $provider->id, '18', ToothEventType::Procedure, ToothEventStatus::Completed);
        $this->recordEvent($organization->id, $patient->id, $provider->id, '21', ToothEventType::Condition, ToothEventStatus::Observed);
        $this->recordEvent($organization->id, $patient->id, $provider->id, '22', ToothEventType::Condition, ToothEventStatus::Completed);

        app(TenantContext::class)->set($organization->id);
        $snapshot = $this->projector->project($patient->id, $organization->id);

        $existingTeeth = array_map(static fn ($entry): string => $entry->tooth->value(), $snapshot->existing());
        $plannedTeeth = array_map(static fn ($entry): string => $entry->tooth->value(), $snapshot->planned());
        $completedTeeth = array_map(static fn ($entry): string => $entry->tooth->value(), $snapshot->completed());
        $problemTeeth = array_map(static fn ($entry): string => $entry->tooth->value(), $snapshot->problems());

        $this->assertSame(['16'], $existingTeeth);
        $this->assertSame(['17'], $plannedTeeth);
        sort($completedTeeth);
        $this->assertSame(['18', '22'], $completedTeeth);
        $this->assertSame(['21'], $problemTeeth);
    }

    /**
     * Pravilo 3/4 iz OdontogramProjector: supersedes_id lanac pobjedjuje u TRENUTNOM prikazu
     * (zub 24), dok stariji-ali-nezamijenjeni dogadjaj (zub 25) i dalje vazi kao trenutno
     * stanje samo zato sto nema noviju verziju — "star" ne znaci "iskljucen".
     */
    public function test_history_filters_by_effective_at_and_excludes_superseded_events(): void
    {
        $organization = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        $provider = $this->makeProvider();

        $originalEvents = $this->recorder->record(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            scope: ToothScope::tooth(FdiToothCode::fromString('24')),
            eventType: ToothEventType::Material,
            status: ToothEventStatus::Observed,
            effectiveAt: CarbonImmutable::parse('2026-01-10 09:00:00', 'UTC'),
        );

        $correctionEvents = $this->recorder->record(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            scope: ToothScope::tooth(FdiToothCode::fromString('24')),
            eventType: ToothEventType::Material,
            status: ToothEventStatus::Observed,
            effectiveAt: CarbonImmutable::parse('2026-03-10 09:00:00', 'UTC'),
            supersedesId: $originalEvents[0]->id,
        );

        $untouchedEvents = $this->recorder->record(
            organizationId: $organization->id,
            patientIdentityId: $patient->id,
            authorProviderId: $provider->id,
            scope: ToothScope::tooth(FdiToothCode::fromString('25')),
            eventType: ToothEventType::Material,
            status: ToothEventStatus::Observed,
            effectiveAt: CarbonImmutable::parse('2026-01-15 09:00:00', 'UTC'),
        );

        app(TenantContext::class)->set($organization->id);

        $current = $this->projector->project($patient->id, $organization->id);
        $currentTooth24 = $current->forTooth(FdiToothCode::fromString('24'));
        $currentTooth25 = $current->forTooth(FdiToothCode::fromString('25'));

        $this->assertCount(1, $currentTooth24);
        $this->assertSame($correctionEvents[0]->id, $currentTooth24[0]->sourceToothEventId);
        $this->assertCount(1, $currentTooth25);
        $this->assertSame($untouchedEvents[0]->id, $currentTooth25[0]->sourceToothEventId);

        $historical = $this->projector->project(
            $patient->id,
            $organization->id,
            CarbonImmutable::parse('2026-02-01 00:00:00', 'UTC'),
        );
        $historicalTooth24 = $historical->forTooth(FdiToothCode::fromString('24'));
        $historicalTooth25 = $historical->forTooth(FdiToothCode::fromString('25'));

        $this->assertCount(1, $historicalTooth24);
        $this->assertSame($originalEvents[0]->id, $historicalTooth24[0]->sourceToothEventId);
        $this->assertCount(1, $historicalTooth25);
        $this->assertSame($untouchedEvents[0]->id, $historicalTooth25[0]->sourceToothEventId);
    }

    /**
     * organization_id filter mora vaziti i eksplicitno (parametar projektora) i implicitno
     * (BelongsToTenant scope preko TenantContext) — pacijent je globalni identitet, ali
     * klinicki zapis je vlasnistvo ordinacije (AGENTS.md "Najvaznija arhitekturna cinjenica").
     */
    public function test_projection_is_isolated_by_organization(): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();
        $patient = PatientIdentity::create([]);
        $providerA = $this->makeProvider();
        $providerB = $this->makeProvider();

        $this->recordEvent($organizationA->id, $patient->id, $providerA->id, '11', ToothEventType::Condition, ToothEventStatus::Observed);
        $this->recordEvent($organizationB->id, $patient->id, $providerB->id, '12', ToothEventType::Condition, ToothEventStatus::Observed);

        app(TenantContext::class)->set($organizationA->id);

        $snapshotA = $this->projector->project($patient->id, $organizationA->id);
        $this->assertSame(['11'], array_map(static fn ($entry): string => $entry->tooth->value(), $snapshotA->entries()));

        $snapshotWithoutExplicitOrg = $this->projector->project($patient->id);
        $this->assertSame(['11'], array_map(static fn ($entry): string => $entry->tooth->value(), $snapshotWithoutExplicitOrg->entries()));

        // Kontradiktoran filter (TenantContext=A, eksplicitni organizationId=B) ne smije
        // procuriti tudje podatke — vraca prazan skup umjesto redova iz B.
        $snapshotMismatch = $this->projector->project($patient->id, $organizationB->id);
        $this->assertSame([], $snapshotMismatch->entries());

        app(TenantContext::class)->set($organizationB->id);
        $snapshotB = $this->projector->project($patient->id, $organizationB->id);
        $this->assertSame(['12'], array_map(static fn ($entry): string => $entry->tooth->value(), $snapshotB->entries()));
    }

    private function recordEvent(
        string $organizationId,
        string $patientIdentityId,
        string $providerId,
        string $toothCode,
        ToothEventType $eventType,
        ToothEventStatus $status,
    ): void {
        $this->recorder->record(
            organizationId: $organizationId,
            patientIdentityId: $patientIdentityId,
            authorProviderId: $providerId,
            scope: ToothScope::tooth(FdiToothCode::fromString($toothCode)),
            eventType: $eventType,
            status: $status,
        );
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o.',
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
    }

    private function makeProvider(): Provider
    {
        return Provider::create([
            'display_name' => 'Dr. Test',
        ]);
    }
}
