<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Triage;

/**
 * T601 — POČETNI, deterministički skup trijažnih pravila (rules-first, NE poziv AI/LLM
 * provajdera — Ustav §1 i plan.md "AI trijaža"). Prevodi strukturisane odgovore upitnika (i,
 * sporedno, slobodan tekst) u kategoriju/hitnost/specijalnost/okvirno trajanje termina.
 *
 * VAŽNA NAPOMENA: ovaj skup pravila NIJE klinički odobren. To je polazna tačka koja MORA proći
 * pregled i potpis licenciranog stomatologa prije puštanja u produkciju (T601 acceptance:
 * "upitnik i red-flag pravila su rules-first, klinički odobreni prije puštanja u produkciju").
 * Ne proširuj ovaj skup pretpostavljajući kliničku validnost — svaka nova grana zahtijeva isti
 * pregled prije produkcije.
 *
 * Crvene zastavice (urgentno medicinski obrasci) NISU ovdje — App\Domain\Emergency\RedFlagEvaluator
 * se poziva PRIJE ove klase iz TriageService i uvijek pobjeđuje (vidi TriageService::assess()).
 * Ova klasa pokriva preostali, "stomatološki hitan ili rutinski" prostor iz
 * docs/product/EMERGENCY-CARE.md tabele — namjerno bez ijedne kopije RedFlagEvaluator ključnih
 * riječi (T601 uputa: reuse, ne duplikacija).
 *
 * Redoslijed pravila je namjeran i fiksan (prvo poklapanje pobjeđuje) — vidi classify().
 */
final class TriageRules
{
    /**
     * @param  array<string, mixed>|null  $structuredAnswers  Očekivani (svi opcioni) ključevi:
     *                                                        'pain_intensity' (int 0-10), 'swelling' (bool), 'fever' (bool). Namjerno BEZ ijednog
     *                                                        identifikacionog polja (T602 PII minimizacija) — pozivalac ne smije ovdje
     *                                                        proslijediti ime/kontakt.
     */
    public function classify(string $freeText, ?array $structuredAnswers): TriageClassification
    {
        $normalized = $this->normalize($freeText);
        $answers = $structuredAnswers ?? [];

        $painIntensity = $this->intOrNull($answers['pain_intensity'] ?? null);
        $swelling = $this->boolOrNull($answers['swelling'] ?? null) ?? false;
        $fever = $this->boolOrNull($answers['fever'] ?? null) ?? false;

        /** @var int $urgentThreshold */
        $urgentThreshold = config('triage.pain_intensity_urgent_threshold', 7);
        /** @var int $soonThreshold */
        $soonThreshold = config('triage.pain_intensity_soon_threshold', 4);

        // 1) Oticanje uz temperaturu — širenje infekcije, dovoljno ozbiljno da nadjača i
        //    intenzitet bola kao prvi kriterij (spreading_infection prije acute_pain).
        if ($swelling && $fever) {
            return $this->build(
                'spreading_infection',
                TriageUrgency::Urgent,
                'Oticanje uz temperaturu — sugeriše širenje infekcije, potrebna hitna procjena stomatologa.',
            );
        }

        // 2) Visok intenzitet bola.
        if ($painIntensity !== null && $painIntensity >= $urgentThreshold) {
            return $this->build('acute_pain', TriageUrgency::Urgent, 'Visok intenzitet bola prijavljen u upitniku.');
        }

        // 3) Dentalna trauma (stomatološki hitan slučaj, ne urgentno medicinski — ide na
        //    ordinaciju, ne na hitnu pomoć).
        if ($this->matchesAny($normalized, $this->keywordConfig('triage.trauma_keywords'))) {
            return $this->build('dental_trauma', TriageUrgency::Urgent, 'Opis odgovara dentalnoj traumi (ispao/slomljen zub).');
        }

        // 4) Umjeren intenzitet bola.
        if ($painIntensity !== null && $painIntensity >= $soonThreshold) {
            return $this->build('moderate_pain', TriageUrgency::Soon, 'Umjeren intenzitet bola prijavljen u upitniku.');
        }

        // 5) Izgubljena plomba/kruna bez drugih znakova hitnosti.
        if ($this->matchesAny($normalized, $this->keywordConfig('triage.lost_restoration_keywords'))) {
            return $this->build('restorative', TriageUrgency::Routine, 'Opis odgovara izgubljenoj plombi/kruni bez znakova hitnosti.');
        }

        // 6) Fallback — nijedno specifično pravilo nije prepoznalo ulaz. Niža confidence
        //    (config('triage.fallback_confidence')) namjerno signalizira da ovo NIJE
        //    poklapanje pravila, nego generički rutinski prijedlog (vidi build()).
        return $this->build(
            'general_inquiry',
            TriageUrgency::Routine,
            'Nijedno specifično pravilo nije prepoznato u opisu — generičan rutinski upit.',
            matched: false,
        );
    }

    /**
     * @return list<string>
     */
    private function keywordConfig(string $key): array
    {
        /** @var mixed $value */
        $value = config($key, []);

        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }

    /**
     * @param  list<string>  $keywords
     */
    private function matchesAny(string $normalized, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if ($keyword !== '' && str_contains($normalized, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function build(string $category, TriageUrgency $urgency, string $rationale, bool $matched = true): TriageClassification
    {
        /** @var array<string, string> $specialties */
        $specialties = config('triage.specialties', []);
        /** @var array<string, array{min: int, max: int}> $durations */
        $durations = config('triage.duration_ranges_minutes', []);

        $duration = $durations[$category] ?? null;

        /** @var float $confidence */
        $confidence = $matched
            ? config('triage.matched_confidence', 1.0)
            : config('triage.fallback_confidence', 0.5);

        return new TriageClassification(
            category: $category,
            urgency: $urgency,
            specialty: $specialties[$category] ?? 'general',
            rationale: $rationale,
            confidence: $confidence,
            durationRange: $duration !== null
                ? ['min_minutes' => (int) $duration['min'], 'max_minutes' => (int) $duration['max']]
                : null,
        );
    }

    private function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function boolOrNull(mixed $value): ?bool
    {
        return is_bool($value) ? $value : null;
    }

    /**
     * Mala slova + skidanje bosanskih/hrvatskih/srpskih dijakritika — ista tehnika kao
     * App\Domain\Emergency\RedFlagEvaluator::normalize(), ali namjerno ZASEBNA implementacija:
     * generički tekst-utility postupak, ne crvena-zastavica podataka koju T601 zabranjuje
     * duplirati (ta zabrana se odnosi na ključne riječi/pravila, ne na ovu petolinijsku
     * normalizaciju).
     */
    private function normalize(string $text): string
    {
        $lower = mb_strtolower($text, 'UTF-8');

        $map = ['č' => 'c', 'ć' => 'c', 'đ' => 'dj', 'š' => 's', 'ž' => 'z'];

        return strtr($lower, $map);
    }
}
