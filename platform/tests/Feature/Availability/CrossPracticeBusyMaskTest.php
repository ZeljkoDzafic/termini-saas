<?php

declare(strict_types=1);

namespace Tests\Feature\Availability;

use App\Domain\Availability\CrossPracticeBusyMask;
use App\Models\ProviderAbsence;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * AVAILABILITY-CLOSURES.md "Cross-practice busy mask" / FR-022: kad stomatolog radi u ordinaciji A
 * i ordinaciji B, zauzece iz A se u B prikazuje ISKLJUCIVO kao neproziran interval, uz saglasnost
 * (`cross_practice_shared`), nikad sa razlogom/nazivom ordinacije/pacijentom.
 */
final class CrossPracticeBusyMaskTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_without_cross_practice_consent_other_organization_sees_nothing(): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();
        $provider = $this->makeProvider();

        app(TenantContext::class)->set($organizationA->id);

        $start = CarbonImmutable::parse('2026-05-04 08:00:00', 'UTC');
        $end = $start->addHours(4);

        ProviderAbsence::create([
            'provider_id' => $provider->id,
            'organization_id' => $organizationA->id,
            'absence_type' => 'sick',
            'slot' => new TimeRange($start, $end),
            'visibility' => 'busy_mask_only',
            'cross_practice_shared' => false,
        ]);

        $mask = new CrossPracticeBusyMask;

        $seenFromB = $mask->busyIntervalSet($provider, $organizationB->id, $start->subDay(), $end->addDay());

        $this->assertTrue($seenFromB->isEmpty(), 'Bez cross_practice_shared, ordinacija B ne smije vidjeti NISTA o odsustvu iz A.');
    }

    public function test_with_cross_practice_consent_other_organization_sees_only_the_interval(): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();
        $provider = $this->makeProvider();

        app(TenantContext::class)->set($organizationA->id);

        $start = CarbonImmutable::parse('2026-05-04 08:00:00', 'UTC');
        $end = $start->addHours(4);

        ProviderAbsence::create([
            'provider_id' => $provider->id,
            'organization_id' => $organizationA->id,
            'absence_type' => 'training',
            'slot' => new TimeRange($start, $end),
            'visibility' => 'details',
            'cross_practice_shared' => true,
            'note' => 'Interna napomena koja NE SMIJE nikad stici do ordinacije B.',
        ]);

        $mask = new CrossPracticeBusyMask;

        $seenFromB = $mask->busyIntervalSet($provider, $organizationB->id, $start->subDay(), $end->addDay());

        $this->assertFalse($seenFromB->isEmpty());
        $ranges = $seenFromB->ranges();
        $this->assertCount(1, $ranges);
        $this->assertNotNull($ranges[0]->start);
        $this->assertNotNull($ranges[0]->end);
        $this->assertTrue($ranges[0]->start->equalTo($start));
        $this->assertTrue($ranges[0]->end->equalTo($end));
    }

    /**
     * NEGATIVNI test: dokazuje da razlog, naziv ordinacije i pacijent NISU u odgovoru — IntervalSet
     * strukturno ne moze nositi nista osim start/end, pa provjeravamo da nijedan detalj ne
     * "iscuri" kroz detailedAbsencesVisibleTo() (koja MORA ostati prazna za cross-practice
     * posmatraca, cak i uz saglasnost).
     */
    public function test_cross_practice_response_never_leaks_reason_organization_name_or_patient(): void
    {
        $organizationA = $this->makeOrganization(['legal_name' => 'Tajna Ordinacija A d.o.o.', 'public_name' => 'Tajna Ordinacija A']);
        $organizationB = $this->makeOrganization();
        $provider = $this->makeProvider();

        app(TenantContext::class)->set($organizationA->id);

        $start = CarbonImmutable::parse('2026-05-04 08:00:00', 'UTC');
        $end = $start->addHours(4);

        $absence = ProviderAbsence::create([
            'provider_id' => $provider->id,
            'organization_id' => $organizationA->id,
            'absence_type' => 'sick',
            'slot' => new TimeRange($start, $end),
            'visibility' => 'details',
            'cross_practice_shared' => true,
            'note' => 'Razlog koji ne smije procuriti u ordinaciju B',
        ]);

        $mask = new CrossPracticeBusyMask;

        // 1. IntervalSet strukturno ne moze nositi nista osim start/end (+ inclusive zastavice) —
        //    nema polja za razlog, naziv organizacije ili pacijenta da bismo ih uopste mogli
        //    slucajno procitati preko ovog puta.
        $seenFromB = $mask->busyIntervalSet($provider, $organizationB->id, $start->subDay(), $end->addDay());
        $ranges = $seenFromB->ranges();
        $this->assertCount(1, $ranges);
        $this->assertSame(['start', 'end', 'startInclusive', 'endInclusive'], array_keys(get_object_vars($ranges[0])));

        // 2. detailedAbsencesVisibleTo() (koja NOSI razlog/note) mora ostati PRAZNA iz ugla
        //    ordinacije B, bez obzira na cross_practice_shared — "details" vidljivost je
        //    rezervisana ISKLJUCIVO za istu ordinaciju koja je odsustvo upisala (T1005/T1006).
        $detailedFromB = $mask->detailedAbsencesVisibleTo($provider, $organizationB->id, $start->subDay(), $end->addDay());
        $this->assertCount(0, $detailedFromB, 'Cross-practice posmatrac NIKAD ne smije dobiti detaljan (sa razlogom) red, cak ni uz saglasnost.');

        // 3. Isti upit iz ugla SOPSTVENE organizacije (A) i dalje vraca detalj — dokazuje da
        //    prethodna praznina nije opsti bug nego namjerno ogranicenje cross-practice pogleda.
        $detailedFromA = $mask->detailedAbsencesVisibleTo($provider, $organizationA->id, $start->subDay(), $end->addDay());
        $this->assertCount(1, $detailedFromA);
        $firstDetail = $detailedFromA->first();
        $this->assertNotNull($firstDetail);
        $this->assertSame($absence->id, $firstDetail->id);
    }
}
