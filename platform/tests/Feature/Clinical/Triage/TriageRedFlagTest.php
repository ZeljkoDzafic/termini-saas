<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical\Triage;

use App\Domain\Clinical\Triage\TriageAssessmentResult;
use App\Domain\Clinical\Triage\TriageService;
use App\Domain\Directory\Search\Coordinates;
use App\Domain\Emergency\EmergencyResponse;
use App\Domain\Emergency\EmergencyRouter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LogicException;
use Tests\TestCase;

/**
 * T601 "crvena zastavica uvijek nudi hitnu uputu i telefonski kontakt, nikad samo 'nastavi
 * popunjavati'" i T905 "crvena zastavica iz trijaže vodi na hitnu uputu (emergency_routing), ne
 * na obični booking". Crvena zastavica MORA nadjačati bilo koje drugo pravilo (npr. blag
 * strukturisan odgovor uz opasan slobodan tekst) i emergency_routing MORA biti popunjen u oba
 * slučaja — sa i bez poznate lokacije (Ustav §8: telefon je uvijek odmah dostupan).
 */
final class TriageRedFlagTest extends TestCase
{
    use DatabaseTransactions;

    public function test_red_flag_always_wins_urgency_regardless_of_mild_structured_answers(): void
    {
        $result = app(TriageService::class)->assess(
            freeText: 'Ne moze disati, otekao vrat.',
            structuredAnswers: ['pain_intensity' => 1, 'swelling' => false, 'fever' => false],
            organizationId: null,
            patientIdentityId: null,
        );

        $this->assertTrue($result->isRedFlag);
        $this->assertSame('emergency', $result->assessment->urgency);
        $this->assertSame('emergency', $result->assessment->output['urgency']);
        $this->assertNotNull($result->emergencyRouting);
    }

    public function test_red_flag_attaches_emergency_routing_with_known_coordinates(): void
    {
        $origin = new Coordinates(43.8563, 18.4131);

        $result = app(TriageService::class)->assess(
            freeText: 'Trauma glave, gubitak svijesti nakon udarca.',
            structuredAnswers: null,
            organizationId: null,
            patientIdentityId: null,
            origin: $origin,
        );

        $this->assertTrue($result->isRedFlag);
        $this->assertInstanceOf(EmergencyResponse::class, $result->emergencyRouting);
        $this->assertSame(EmergencyRouter::EMERGENCY_NOTICE, $result->emergencyRouting->emergencyNotice);
        $this->assertNotSame('', $result->emergencyRouting->emergencyPhonePublic);
    }

    public function test_red_flag_attaches_phone_only_emergency_routing_without_coordinates(): void
    {
        $result = app(TriageService::class)->assess(
            freeText: 'Krvarenje ne prestaje nakon vadjenja zuba.',
            structuredAnswers: null,
            organizationId: null,
            patientIdentityId: null,
            origin: null,
        );

        $this->assertTrue($result->isRedFlag);
        $this->assertNotNull($result->emergencyRouting);
        $this->assertSame([], $result->emergencyRouting->locations);
        $this->assertSame(EmergencyRouter::EMERGENCY_NOTICE, $result->emergencyRouting->emergencyNotice);
        $this->assertNotSame('', $result->emergencyRouting->emergencyPhonePublic);
    }

    public function test_non_red_flag_input_never_gets_emergency_routing(): void
    {
        $result = app(TriageService::class)->assess(
            freeText: 'Blag bol prilikom zagrizanja.',
            structuredAnswers: ['pain_intensity' => 2],
            organizationId: null,
            patientIdentityId: null,
            origin: new Coordinates(43.8563, 18.4131),
        );

        $this->assertFalse($result->isRedFlag);
        $this->assertNull($result->emergencyRouting);
    }

    public function test_result_object_structurally_forbids_red_flag_without_emergency_routing(): void
    {
        $assessment = app(TriageService::class)->assess(
            freeText: 'Otecen vrat, gusi se.',
            structuredAnswers: null,
            organizationId: null,
            patientIdentityId: null,
        )->assessment;

        $this->expectException(LogicException::class);

        new TriageAssessmentResult($assessment, isRedFlag: true, emergencyRouting: null);
    }
}
