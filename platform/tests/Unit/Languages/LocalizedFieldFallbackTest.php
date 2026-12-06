<?php

declare(strict_types=1);

namespace Tests\Unit\Languages;

use App\Domain\Directory\Languages\LocalizedField;
use App\Models\ClinicalNote;
use LogicException;
use Tests\TestCase;

/**
 * T1105 — fallback ponasanje lokalizovanih `jsonb` polja (LANGUAGES-I18N.md "Lokalizacija
 * sadrzaja"): kad prevod za trazeni jezik ne postoji, koristi se definisani fallback (UI locale
 * organizacije, pa engleski, pa prvi dostupan), NIKAD prazan string.
 *
 * Dokumentovan dizajn za potpuno prazno polje: resolve() vraca NULL (ne prazan string) — pozivalac
 * odlucuje sta prikazati; prazan string bi se tiho renderovao kao "nema sadrzaja" bez sanse da se
 * razlika primijeti. Testovi ne diraju bazu — cista logika nad nizovima.
 */
final class LocalizedFieldFallbackTest extends TestCase
{
    public function test_returns_requested_language_when_translation_exists(): void
    {
        $localized = ['bs' => 'Zatvoreno zbog renoviranja', 'en' => 'Closed for renovation'];

        $this->assertSame('Zatvoreno zbog renoviranja', LocalizedField::resolve($localized, 'bs'));

        // Prisutan trazeni jezik pobjedjuje i kad je eksplicitni fallback takodje prisutan.
        $this->assertSame(
            'Zatvoreno zbog renoviranja',
            LocalizedField::resolve($localized, 'bs', 'en'),
        );
    }

    public function test_falls_back_to_english_when_requested_language_is_missing(): void
    {
        $localized = ['en' => 'Closed for renovation', 'sl' => 'Zaprto zaradi prenove'];

        // Bez eksplicitnog fallbacka: en je DEFAULT_FALLBACK_LANGUAGE.
        $this->assertSame('Closed for renovation', LocalizedField::resolve($localized, 'mk'));

        // Eksplicitni fallback (npr. UI locale organizacije) ima prednost PRED engleskim.
        $this->assertSame(
            'Zaprto zaradi prenove',
            LocalizedField::resolve($localized, 'mk', 'sl'),
        );
    }

    public function test_falls_back_to_first_available_when_even_english_is_missing(): void
    {
        $localized = ['hr' => 'Zatvoreno zbog preuređenja'];

        $this->assertSame('Zatvoreno zbog preuređenja', LocalizedField::resolve($localized, 'mk'));

        // Prazan string se tretira kao NEPOSTOJECI prevod — preskace se do prvog stvarnog sadrzaja.
        $this->assertSame(
            'Затворено поради реновирање',
            LocalizedField::resolve(['sl' => '', 'mk' => 'Затворено поради реновирање'], 'bs'),
        );
    }

    public function test_completely_empty_field_returns_null_not_empty_string(): void
    {
        $this->assertNull(LocalizedField::resolve([], 'bs'));

        // Polje sa iskljucivo praznim stringovima je semanticki prazno — takodje null.
        $this->assertNull(LocalizedField::resolve(['bs' => '', 'en' => ''], 'bs'));
    }

    public function test_clinical_models_are_rejected_by_the_guard(): void
    {
        // Ustav §1: klinicki sadrzaj se NE prevodi ovim mehanizmom — guard mora baciti izuzetak.
        $this->expectException(LogicException::class);

        LocalizedField::assertNotClinicalModel(new ClinicalNote);
    }
}
