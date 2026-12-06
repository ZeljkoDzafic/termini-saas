<?php

declare(strict_types=1);

namespace Tests\Feature\Emergency;

use App\Domain\Emergency\RedFlagEvaluator;
use Tests\TestCase;

/**
 * EMERGENCY-CARE.md "Stomatoloski hitan slucaj vs urgentno medicinski slucaj": RULES-FIRST crvene
 * zastavice (otok koji ugrozava disajni put, temperatura sa sirenjem infekcije, trauma glave,
 * nekontrolisano krvarenje), NE AI. Nema DB zavisnosti — cista pravila nad tekstom.
 */
final class RedFlagEvaluatorTest extends TestCase
{
    public function test_airway_threatening_swelling_triggers_red_flag(): void
    {
        $result = (new RedFlagEvaluator)->evaluate('Pacijent ima jako oticanje vrata i otezano disanje od jutros.');

        $this->assertTrue($result->isRedFlag);
        $this->assertSame('airway_threatening_swelling', $result->reasonCode);
    }

    public function test_spreading_infection_fever_triggers_red_flag(): void
    {
        $result = (new RedFlagEvaluator)->evaluate('Ima visoku temperaturu i sirenje infekcije od preksinoc.');

        $this->assertTrue($result->isRedFlag);
        $this->assertSame('spreading_infection_fever', $result->reasonCode);
    }

    public function test_head_trauma_triggers_red_flag(): void
    {
        $result = (new RedFlagEvaluator)->evaluate('Udarac u glavu prilikom pada, kratak gubitak svijesti.');

        $this->assertTrue($result->isRedFlag);
        $this->assertSame('head_or_jaw_trauma', $result->reasonCode);
    }

    public function test_uncontrolled_bleeding_triggers_red_flag(): void
    {
        $result = (new RedFlagEvaluator)->evaluate('Krvarenje ne prestaje vec dva sata nakon vadjenja zuba.');

        $this->assertTrue($result->isRedFlag);
        $this->assertSame('uncontrolled_bleeding', $result->reasonCode);
    }

    public function test_matching_is_diacritic_insensitive(): void
    {
        // Isti kljucni izraz bez dijakritika ("gusi se" umjesto "guši se") mora i dalje okinuti.
        $withDiacritics = (new RedFlagEvaluator)->evaluate('Dijete se guši i ne može disati normalno.');
        $withoutDiacritics = (new RedFlagEvaluator)->evaluate('Dijete se gusi i ne moze disati normalno.');

        $this->assertTrue($withDiacritics->isRedFlag);
        $this->assertTrue($withoutDiacritics->isRedFlag);
    }

    public function test_ordinary_dental_pain_does_not_trigger_red_flag(): void
    {
        // Stomatoloski hitan slucaj (jaka zubobolja) NIJE urgentno medicinski slucaj —
        // EMERGENCY-CARE.md tabela — pa ne smije okinuti crvenu zastavicu.
        $result = (new RedFlagEvaluator)->evaluate('Jaka zubobolja od juce, bol se siri ka uhu.');

        $this->assertFalse($result->isRedFlag);
        $this->assertNull($result->reasonCode);
    }

    public function test_empty_text_does_not_trigger_red_flag(): void
    {
        $result = (new RedFlagEvaluator)->evaluate('');

        $this->assertFalse($result->isRedFlag);
    }
}
