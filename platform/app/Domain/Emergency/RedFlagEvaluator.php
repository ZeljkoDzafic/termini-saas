<?php

declare(strict_types=1);

namespace App\Domain\Emergency;

/**
 * EMERGENCY-CARE.md "Stomatoloski hitan slucaj vs urgentno medicinski slucaj" / plan.md "AI
 * trijaza": RULES-FIRST crvene zastavice, ne AI/LLM — otok koji ugrozava disajni put, temperatura
 * sa sirenjem infekcije, trauma glave, nekontrolisano krvarenje. Crvena zastavica vodi na hitnu
 * uputu (EmergencyRouter), ne na obican booking (Ustav §1).
 *
 * Namjerno jednostavno poredjenje kljucnih rijeci nad normalizovanim (bez dijakritika, malim
 * slovima) tekstom — deterministicno i objasnjivo pravilo, ne statisticki/AI model. Ovo NIJE
 * konacna klinicka trijaza (spec.md US-07 ostaje ogranicena na strukturisano usmjeravanje uz
 * ljudsku potvrdu, EMERGENCY-CARE.md "Granice"), samo siguran "kad se posumnjas, preusmjeri"
 * prvi filter.
 */
final class RedFlagEvaluator
{
    /**
     * @var array<string, list<string>>
     */
    private const array RULES = [
        // Otok koji ugrozava/prijeti disajnom putu.
        'airway_threatening_swelling' => [
            'otezano disanje', 'otecen vrat', 'oticanje vrata', 'otok vrata', 'otok grla',
            'gusi se', 'davi se', 'ne moze disati', 'zatvara disajni put',
        ],
        // Temperatura sa sirenjem infekcije.
        'spreading_infection_fever' => [
            'visoka temperatura', 'temperatura sa sirenjem', 'sirenje infekcije', 'sepsa', 'groznica i otok',
        ],
        // Trauma glave/vilice.
        'head_or_jaw_trauma' => [
            'trauma glave', 'udarac u glavu', 'gubitak svijesti', 'nesvjestica nakon udarca', 'sumnja na frakturu vilice', 'slomljena vilica',
        ],
        // Nekontrolisano krvarenje.
        'uncontrolled_bleeding' => [
            'krvarenje ne prestaje', 'obilno krvarenje', 'nekontrolisano krvarenje', 'krvarenje se ne zaustavlja',
        ],
    ];

    public function evaluate(string $freeTextSymptoms): RedFlagResult
    {
        $normalized = $this->normalize($freeTextSymptoms);

        foreach (self::RULES as $reasonCode => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($normalized, $keyword)) {
                    return RedFlagResult::triggered($reasonCode);
                }
            }
        }

        return RedFlagResult::clear();
    }

    /**
     * Mala slova + skidanje bosanskih/hrvatskih/srpskih dijakritika, tako da pravilo pogodi bez
     * obzira da li je korisnik ukucao "guši" ili "gusi".
     */
    private function normalize(string $text): string
    {
        $lower = mb_strtolower($text, 'UTF-8');

        $map = [
            'č' => 'c', 'ć' => 'c', 'đ' => 'dj', 'š' => 's', 'ž' => 'z',
        ];

        return strtr($lower, $map);
    }
}
