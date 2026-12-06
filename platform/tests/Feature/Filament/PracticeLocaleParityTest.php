<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use Illuminate\Support\Facades\App;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * Spec 002 UX-07 / PX-00 — Practice panel je prevodiv u svih 7 UI jezika.
 *
 * (a) lang/<locale>/practice.php ima identican skup kljuceva kao referentni lang/sr/practice.php;
 * (b) nijedna vrijednost nije prazna ni jednaka svom kljucu;
 * (c) nijedan fajl Practice panela van LEGACY_ALLOWLIST nema zakucan korisnicki tekst;
 * (d) navigacione grupe prate jezik korisnika.
 */
final class PracticeLocaleParityTest extends TestCase
{
    /** @var list<string> */
    private const array LOCALES = ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'];

    /**
     * Fajlovi napisani prije spec 002 sa zakucanim bosanskim tekstom. Kartice PX-I1..PX-I4
     * (.specify/specs/002-practice-experience/tasks.md) uklanjaju svoje fajlove odavde; na kraju
     * lista mora biti prazna. NOVI fajl se ovdje nikad ne dodaje.
     *
     * @var list<string>
     */
    private const array LEGACY_ALLOWLIST = [
        'app/Filament/Practice/Resources/Allergies/',
        'app/Filament/Practice/Resources/ClinicalNotes/',
        'app/Filament/Practice/Resources/Conditions/',
        'app/Filament/Practice/Resources/EmergencyDutyShifts/',
        'app/Filament/Practice/Resources/Encounters/',
        'app/Filament/Practice/Resources/LocationClosures/',
        'app/Filament/Practice/Resources/LocationLanguages/',
        'app/Filament/Practice/Resources/LocationOpeningHours/',
        'app/Filament/Practice/Resources/Locations/',
        'app/Filament/Practice/Resources/Medications/',
        'app/Filament/Practice/Resources/OrganizationPatientRecords/',
        'app/Filament/Practice/Resources/Procedures/',
        'app/Filament/Practice/Resources/ProviderAbsences/',
        'app/Filament/Practice/Resources/ProviderCredentials/',
        'app/Filament/Practice/Resources/ProviderEducation/',
        'app/Filament/Practice/Resources/ProviderEngagements/',
        'app/Filament/Practice/Resources/ProviderLanguages/',
        'app/Filament/Practice/Resources/ProviderProfiles/',
        'app/Filament/Practice/Resources/Resources/',
        'app/Filament/Practice/Resources/Services/',
        'app/Filament/Practice/Resources/TreatmentPlans/',
        'app/Filament/Practice/Resources/TriageAssessments/',
        'resources/views/filament/practice/resources/organization-patient-records/',
    ];

    /**
     * Obrasci koji otkrivaju zakucan tekst: Filament metoda ili static property sa doslovnim
     * stringom koji pocinje velikim slovom, ili Blade tekst izmedju tagova.
     *
     * @var list<string>
     */
    private const array HARDCODED_PATTERNS = [
        '/->(label|title|body|heading|description|placeholder|helperText|modalHeading|modalDescription|modalSubmitActionLabel|emptyStateHeading|emptyStateDescription|badgeTooltip|tooltip)\(\s*\'\p{Lu}/u',
        '/\$(navigationLabel|modelLabel|pluralModelLabel|title)\s*=\s*\'/u',
        '/(Section|Tab|Fieldset)::make\(\s*\'\p{Lu}/u',
    ];

    public function test_every_locale_has_identical_practice_keys(): void
    {
        $reference = $this->flatKeys('sr');
        $this->assertNotEmpty($reference);

        foreach (self::LOCALES as $locale) {
            $keys = $this->flatKeys($locale);

            $this->assertSame([], array_values(array_diff($reference, $keys)), "lang/{$locale}/practice.php nema kljuceve iz lang/sr/practice.php");
            $this->assertSame([], array_values(array_diff($keys, $reference)), "lang/{$locale}/practice.php ima kljuceve kojih nema u lang/sr/practice.php");
        }
    }

    public function test_no_translation_is_empty_or_untranslated(): void
    {
        foreach (self::LOCALES as $locale) {
            foreach ($this->flatten($this->load($locale)) as $key => $value) {
                $this->assertNotSame('', trim($value), "{$locale}: practice.{$key} je prazan");
                $this->assertNotSame('practice.'.$key, $value, "{$locale}: practice.{$key} nije preveden");
            }
        }
    }

    public function test_placeholders_match_reference_in_every_locale(): void
    {
        $reference = $this->flatten($this->load('sr'));

        foreach (self::LOCALES as $locale) {
            foreach ($this->flatten($this->load($locale)) as $key => $value) {
                $this->assertSame(
                    $this->placeholders($reference[$key] ?? ''),
                    $this->placeholders($value),
                    "{$locale}: practice.{$key} ima druge :placeholdere od referentnog fajla",
                );
            }
        }
    }

    public function test_practice_panel_has_no_hardcoded_text_outside_legacy_allowlist(): void
    {
        $violations = [];

        foreach ([app_path('Filament/Practice'), resource_path('views/filament/practice')] as $root) {
            if (! is_dir($root)) {
                continue;
            }

            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
                if (! $file->isFile() || ! in_array($file->getExtension(), ['php'], true)) {
                    continue;
                }

                $relative = str_replace(base_path().'/', '', $file->getPathname());

                if ($this->isLegacy($relative)) {
                    continue;
                }

                $contents = (string) file_get_contents($file->getPathname());

                foreach (self::HARDCODED_PATTERNS as $pattern) {
                    if (preg_match($pattern, $contents, $match) === 1) {
                        $violations[] = $relative.': '.$match[0];
                    }
                }
            }
        }

        $this->assertSame([], $violations, "Zakucan tekst u Practice panelu — koristi PracticeLang::t('practice.*') (spec 002, plan.md § Prevodi).");
    }

    public function test_legacy_allowlist_entries_still_exist(): void
    {
        foreach (self::LEGACY_ALLOWLIST as $path) {
            $this->assertDirectoryExists(base_path($path), "Uklonite {$path} sa LEGACY_ALLOWLIST — ne postoji vise.");
        }
    }

    public function test_navigation_groups_follow_user_locale(): void
    {
        App::setLocale('en');
        $this->assertSame('Schedule', PracticeNavigationGroup::Schedule->getLabel());

        App::setLocale('sr-Cyrl');
        $this->assertSame('Распоред', PracticeNavigationGroup::Schedule->getLabel());

        App::setLocale('hr');
        $this->assertSame('Pacijenti i karton', PracticeNavigationGroup::Patients->getLabel());
    }

    public function test_appointment_count_uses_correct_plural_form_per_language(): void
    {
        $cases = [
            'sr' => [1 => '1 termin', 2 => '2 termina', 5 => '5 termina', 21 => '21 termin'],
            'sr-Cyrl' => [1 => '1 термин', 3 => '3 термина', 21 => '21 термин'],
            'hr' => [1 => '1 termin', 4 => '4 termina', 11 => '11 termina'],
            'sl' => [1 => '1 termin', 2 => '2 termina', 3 => '3 termini', 5 => '5 terminov'],
            'mk' => [1 => '1 термин', 2 => '2 термини'],
            'en' => [1 => '1 appointment', 0 => '0 appointments'],
        ];

        foreach ($cases as $locale => $expectations) {
            App::setLocale($locale);

            foreach ($expectations as $count => $expected) {
                $this->assertSame($expected, PracticeLang::choice('practice.calendar.appointments_count', $count), "{$locale} {$count}");
            }
        }
    }

    private function isLegacy(string $relative): bool
    {
        foreach (self::LEGACY_ALLOWLIST as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(string $locale): array
    {
        $path = lang_path($locale.'/practice.php');
        $this->assertFileExists($path);

        /** @var array<string, mixed> $data */
        $data = require $path;

        return $data;
    }

    /**
     * @return list<string>
     */
    private function flatKeys(string $locale): array
    {
        $keys = array_keys($this->flatten($this->load($locale)));
        sort($keys);

        return $keys;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<string, string>
     */
    private function flatten(array $data, string $prefix = ''): array
    {
        $flat = [];

        foreach ($data as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                $flat += $this->flatten($value, $path);
            } else {
                $flat[$path] = is_string($value) ? $value : '';
            }
        }

        return $flat;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $value): array
    {
        preg_match_all('/:([a-z_]+)/', $value, $matches);
        // Skup, ne broj: oblici mnozine ponavljaju :count razlicit broj puta (sl ima 4, mk 2).
        $found = array_values(array_unique($matches[1]));
        sort($found);

        return $found;
    }
}
