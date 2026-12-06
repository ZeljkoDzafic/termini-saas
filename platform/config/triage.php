<?php

declare(strict_types=1);

/**
 * T601 — pragovi i ključne riječi za App\Domain\Clinical\Triage\TriageRules, izdvojeni iz koda
 * da se mogu podešavati bez redeploya (npr. klinički tim promijeni prag bola bez novog pull
 * requesta na PHP kod).
 *
 * VAŽNA NAPOMENA (T601 acceptance): ovo je POČETNI, NEKLINIČKI ODOBREN skup pravila. Predstavlja
 * polaznu tačku koja MORA proći pregled i potpis licenciranog stomatologa prije puštanja u
 * produkciju — ne mijenjaj pragove/ključne riječi pretpostavljajući kliničku validnost.
 */
return [

    /*
     * Prag intenziteta bola (0-10 skala iz strukturisanog upitnika, ključ 'pain_intensity')
     * iznad (uključujući) kojeg se predlaže 'urgent' hitnost.
     */
    'pain_intensity_urgent_threshold' => 7,

    /*
     * Prag intenziteta bola iznad (uključujući) kojeg se predlaže 'soon' hitnost (uskoro, ali
     * ne nužno isti dan) — ispod ovog praga ide u 'routine' granu (osim ako neko drugo pravilo
     * ne pogodi prije).
     */
    'pain_intensity_soon_threshold' => 4,

    /*
     * Ključne riječi (bez dijakritika, malim slovima — App\Domain\Clinical\Triage\TriageRules
     * normalizuje ulazni tekst istom tehnikom kao App\Domain\Emergency\RedFlagEvaluator, ali ovo
     * NIJE ista lista niti isti podatak) koje ukazuju na dentalnu traumu (ispao/slomljen zub).
     *
     * NIJE isto što i RedFlagEvaluator — taj pokriva urgentno medicinske crvene zastavice
     * (docs/product/EMERGENCY-CARE.md "Stomatološki hitan slučaj vs urgentno medicinski
     * slučaj"). Ova lista pokriva stomatološki hitan slučaj koji i dalje ide na ordinaciju, ne
     * na hitnu pomoć.
     */
    'trauma_keywords' => [
        'ispao zub', 'izbijen zub', 'slomljen zub', 'polomljen zub', 'avulzija',
    ],

    /*
     * Ključne riječi koje ukazuju na izgubljenu plombu/krunu bez drugih znakova hitnosti.
     */
    'lost_restoration_keywords' => [
        'ispala plomba', 'izgubljena plomba', 'ispala kruna', 'slomljena kruna',
    ],

    /*
     * Predložena specijalnost po kategoriji koju App\Domain\Clinical\Triage\TriageRules dodijeli
     * (spec.md US-07 "specijalnost").
     */
    'specialties' => [
        'spreading_infection' => 'oral_surgery',
        'dental_trauma' => 'oral_surgery',
        'acute_pain' => 'endodontics',
        'moderate_pain' => 'general',
        'restorative' => 'general',
        'general_inquiry' => 'general',
    ],

    /*
     * Okviran, informativan (ne obavezujući) raspon trajanja termina u minutama po kategoriji.
     */
    'duration_ranges_minutes' => [
        'spreading_infection' => ['min' => 30, 'max' => 60],
        'dental_trauma' => ['min' => 30, 'max' => 60],
        'acute_pain' => ['min' => 30, 'max' => 45],
        'moderate_pain' => ['min' => 20, 'max' => 40],
        'restorative' => ['min' => 20, 'max' => 30],
        'general_inquiry' => ['min' => 15, 'max' => 30],
    ],

    /*
     * "confidence" NIJE statistička vjerovatnoća — ovo nije probabilistički model, nego
     * deterministički skup pravila (Ustav §1). 1.0 znači "pravilo je jednoznačno pogodilo ulaz";
     * nižu vrijednost dobija samo generički fallback kad nijedno specifično pravilo nije
     * prepoznato (T602 "confidence" polje mora postojati, ali ne smije glumiti lažan
     * probabilistički broj — vidi App\Domain\Clinical\Triage\TriageRules::build()).
     */
    'matched_confidence' => 1.0,
    'fallback_confidence' => 0.5,
];
