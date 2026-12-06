<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical\Triage;

use App\Domain\Clinical\Triage\TriageService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * T604 "postoji evaluation set za regresiono testiranje promjene prompta/modela" — za
 * deterministički rules engine (nema pravog "prompta/modela" u v1, Ustav §1/plan.md), njegov
 * evaluation set JESTE test suite: tabela poznatih ulaza -> očekivana kategorija/hitnost, koja
 * puca čim neko promijeni prag/ključnu riječ u config/triage.php ili logiku u TriageRules na
 * način koji mijenja postojeće ponašanje bez namjere.
 *
 * Slučajevi su namjerno poređani da pokriju: prioritet pravila (spreading_infection prije
 * acute_pain, trauma prije moderate_pain), obje granice pragova, i fallback granu.
 */
final class TriageEvaluationSetTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @return iterable<string, array{string, array<string, mixed>|null, string, string}>
     */
    public static function cases(): iterable
    {
        yield 'crvena zastavica: otezano disanje' => ['Ne moze disati, gusi se.', null, 'urgent_medical_red_flag', 'emergency'];
        yield 'crvena zastavica: trauma glave' => ['Trauma glave, sumnja na frakturu vilice.', null, 'urgent_medical_red_flag', 'emergency'];
        yield 'crvena zastavica: nekontrolisano krvarenje' => ['Obilno krvarenje koje ne prestaje.', null, 'urgent_medical_red_flag', 'emergency'];
        yield 'oticanje i temperatura -> spreading_infection' => ['Bol i oticanje.', ['swelling' => true, 'fever' => true], 'spreading_infection', 'urgent'];
        yield 'oticanje+temperatura pobjedjuje i uz nizak bol' => ['Blag bol uz oticanje.', ['pain_intensity' => 1, 'swelling' => true, 'fever' => true], 'spreading_infection', 'urgent'];
        yield 'visok intenzitet bola (prag 7) -> acute_pain' => ['Jak bol u zubu vec dva dana.', ['pain_intensity' => 7], 'acute_pain', 'urgent'];
        yield 'vrlo visok intenzitet bola -> acute_pain' => ['Nepodnosljiv bol.', ['pain_intensity' => 10], 'acute_pain', 'urgent'];
        yield 'dentalna trauma (ispao zub) -> dental_trauma' => ['Ispao zub nakon pada.', null, 'dental_trauma', 'urgent'];
        yield 'dentalna trauma pobjedjuje nad umjerenim bolom' => ['Slomljen zub, blago boli.', ['pain_intensity' => 5], 'dental_trauma', 'urgent'];
        yield 'umjeren intenzitet bola (prag 4) -> moderate_pain' => ['Bol prisutan par dana.', ['pain_intensity' => 4], 'moderate_pain', 'soon'];
        yield 'umjeren intenzitet bola (6) -> moderate_pain' => ['Bol prisutan par dana.', ['pain_intensity' => 6], 'moderate_pain', 'soon'];
        yield 'ispod praga umjerenog bola -> general_inquiry' => ['Povremen blag bol.', ['pain_intensity' => 3], 'general_inquiry', 'routine'];
        yield 'izgubljena plomba -> restorative' => ['Ispala plomba jucer.', null, 'restorative', 'routine'];
        yield 'izgubljena kruna -> restorative' => ['Slomljena kruna na gornjem zubu.', null, 'restorative', 'routine'];
        yield 'generican upit bez strukturisanih odgovora -> general_inquiry fallback' => ['Zanima me opsta konsultacija.', null, 'general_inquiry', 'routine'];
        yield 'nula intenzitet bola -> general_inquiry fallback' => ['Nema posebnih tegoba.', ['pain_intensity' => 0], 'general_inquiry', 'routine'];
    }

    public function test_known_input_lands_in_expected_category_and_urgency_bucket(): void
    {
        foreach (self::cases() as $label => [$freeText, $structuredAnswers, $expectedCategory, $expectedUrgency]) {
            $result = app(TriageService::class)->assess(
                freeText: $freeText,
                structuredAnswers: $structuredAnswers,
                organizationId: null,
                patientIdentityId: null,
            );

            $this->assertSame($expectedCategory, $result->assessment->output['category'], "Slucaj: {$label} (kategorija)");
            $this->assertSame($expectedUrgency, $result->assessment->output['urgency'], "Slucaj: {$label} (hitnost)");
            $this->assertSame($expectedUrgency, $result->assessment->urgency, "Slucaj: {$label} (urgency kolona)");
        }
    }

    /**
     * T604 "triage_assessments čuva model_name, model_version, prompt_version za svaki
     * rezultat" — provjerava se preko cijelog evaluation seta, ne samo jednog slucaja, jer se
     * ova tri polja pisu identicno bez obzira na granu koju TriageService uzme (crvena
     * zastavica ili TriageRules).
     */
    public function test_every_result_records_model_prompt_audit_fields(): void
    {
        foreach (self::cases() as $label => [$freeText, $structuredAnswers]) {
            $result = app(TriageService::class)->assess(
                freeText: $freeText,
                structuredAnswers: $structuredAnswers,
                organizationId: null,
                patientIdentityId: null,
            );

            $this->assertSame('rules-engine', $result->assessment->model_name, "Slucaj: {$label}");
            $this->assertSame('v1', $result->assessment->model_version, "Slucaj: {$label}");
            $this->assertSame('v1', $result->assessment->prompt_version, "Slucaj: {$label}");
            $this->assertNull($result->assessment->reviewed_by, "Slucaj: {$label}");
            $this->assertNull($result->assessment->reviewed_at, "Slucaj: {$label}");
        }
    }
}
