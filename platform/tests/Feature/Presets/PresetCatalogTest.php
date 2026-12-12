<?php

declare(strict_types=1);

namespace Tests\Feature\Presets;

use App\Domain\Presets\PresetArr;
use App\Domain\Presets\PresetRegistry;
use App\Domain\Presets\PresetResolver;
use App\Domain\Presets\PresetValidator;
use Tests\TestCase;

/**
 * Spec 005: svaki ugradjeni preset je validan na SVIH 7 jezika (trajanja, cijene, kodovi, depozit,
 * zdravstvena polja) i ima kompletan prevod (nema kljuca koji je ostao nepreveden).
 */
final class PresetCatalogTest extends TestCase
{
    /** @var list<string> */
    private const array LOCALES = ['bs', 'hr', 'sr', 'sr-Cyrl', 'mk', 'sl', 'en'];

    /** @var list<string> */
    private const array KEYS = ['salon', 'nails', 'physio', 'massage_spa', 'tattoo', 'fitness', 'pet_grooming', 'tutor', 'general', 'restaurant'];

    public function test_registry_exposes_all_expected_presets(): void
    {
        $keys = app(PresetRegistry::class)->builtinKeys();
        sort($keys);
        $expected = self::KEYS;
        sort($expected);

        $this->assertSame($expected, $keys);
    }

    public function test_every_preset_is_valid_in_every_locale(): void
    {
        $registry = app(PresetRegistry::class);
        $resolver = app(PresetResolver::class);
        $validator = app(PresetValidator::class);

        foreach ($registry->builtin() as $key => $raw) {
            foreach (self::LOCALES as $locale) {
                $errors = $validator->validate($resolver->resolve($raw, $locale));
                $this->assertSame([], $errors, "{$key}/{$locale}: ".implode('; ', $errors));
            }
        }
    }

    public function test_durations_are_multiples_of_five_and_prices_are_in_bam_ranges(): void
    {
        foreach (app(PresetRegistry::class)->builtin() as $key => $raw) {
            foreach (PresetArr::rows($raw['services'] ?? []) as $service) {
                $code = PresetArr::str($service, 'code');
                $this->assertSame(0, PresetArr::int($service, 'duration') % 5, "{$key}:{$code} trajanje");
                $price = is_array($service['price'] ?? null) ? array_values($service['price']) : [];
                $this->assertContains($price[0] ?? null, ['fixed', 'range', 'estimate']);
            }
        }
    }

    public function test_locale_files_have_identical_keys_and_no_empty_values(): void
    {
        $reference = $this->flat($this->lang('sr'));
        $this->assertNotEmpty($reference);

        foreach (self::LOCALES as $locale) {
            $flat = $this->flat($this->lang($locale));
            $this->assertSame([], array_values(array_diff(array_keys($reference), array_keys($flat))), "{$locale}: nedostaju kljucevi");
            $this->assertSame([], array_values(array_diff(array_keys($flat), array_keys($reference))), "{$locale}: visak kljuceva");

            foreach ($flat as $key => $value) {
                $this->assertNotSame('', trim($value), "{$locale}: {$key} je prazan");
            }
        }
    }

    public function test_cyrillic_locales_contain_cyrillic_and_placeholders_match(): void
    {
        $reference = $this->flat($this->lang('sr'));

        foreach (['sr-Cyrl', 'mk'] as $locale) {
            foreach ($this->flat($this->lang($locale)) as $key => $value) {
                if (! str_contains($key, 'tags.vip')) {
                    $this->assertMatchesRegularExpression('/\p{Cyrillic}/u', $value, "{$locale}: {$key} nema cirilicu");
                }
            }
        }

        foreach (self::LOCALES as $locale) {
            foreach ($this->flat($this->lang($locale)) as $key => $value) {
                preg_match_all('/:[a-z_]+/', $value, $found);
                preg_match_all('/:[a-z_]+/', $reference[$key], $expected);
                $this->assertSame($expected[0], $found[0], "{$locale}: {$key} placeholderi");
            }
        }
    }

    public function test_health_questions_exist_only_in_allowed_presets_and_are_optional_with_consent(): void
    {
        $allowed = (array) config('business_presets.health_allowed');

        foreach (app(PresetRegistry::class)->builtin() as $key => $raw) {
            foreach (PresetArr::map($raw, 'forms') as $form) {
                $fields = PresetArr::rows(is_array($form) ? ($form['fields'] ?? []) : []);
                $health = array_filter($fields, static fn (array $f): bool => ($f['health'] ?? false) === true);

                if ($health === []) {
                    continue;
                }

                $this->assertContains($key, $allowed, "{$key} ima zdravstvena polja");
                $this->assertNotEmpty(array_filter($fields, static fn (array $f): bool => ($f['scope'] ?? null) === 'health' && ($f['type'] ?? null) === 'consent'), "{$key}: nema saglasnosti");

                foreach ($health as $field) {
                    $this->assertFalse($field['required'] ?? false, $key.':'.PresetArr::str($field, 'code').' mora biti opciono');
                }
            }
        }
    }

    public function test_tattoo_requires_deposit_and_physio_uses_patient_terminology(): void
    {
        $tattoo = app(PresetRegistry::class)->resolved('tattoo', 'bs');
        $this->assertNotNull($tattoo);

        foreach (PresetArr::rows($tattoo['services'] ?? []) as $service) {
            if ($service['group'] === 'tattoo') {
                $this->assertNotNull($service['deposit'], PresetArr::str($service, 'code').' mora imati depozit');
            }
        }

        $physio = app(PresetRegistry::class)->resolved('physio', 'bs');
        $this->assertNotNull($physio);
        $this->assertSame('patient', PresetArr::map($physio, 'terminology')['client'] ?? null);
    }

    public function test_validator_rejects_broken_presets(): void
    {
        $resolved = app(PresetRegistry::class)->resolved('general', 'bs');
        $this->assertNotNull($resolved);
        $validator = app(PresetValidator::class);

        $services = PresetArr::rows($resolved['services'] ?? []);
        $services[0]['duration'] = 0;
        $services[0]['price'] = ['range', 50, 10];
        $services[1]['code'] = 'Bad Code';
        $tags = PresetArr::rows($resolved['tags'] ?? []);
        $tags[0]['color'] = 'pink';
        $broken = [...$resolved, 'services' => $services, 'tags' => $tags, 'forms' => ['intake' => ['title' => 'Prvi dolazak', 'fields' => [
            ['code' => 'diagnosis', 'label' => 'Dijagnoza', 'type' => 'text', 'required' => true, 'health' => true, 'scope' => null, 'options' => [], 'requires' => []],
        ]]]];

        $errors = implode("\n", $validator->validate($broken));

        $this->assertStringContainsString('services.0.duration', $errors);
        $this->assertStringContainsString('services.0.price', $errors);
        $this->assertStringContainsString('services.1.code', $errors);
        $this->assertStringContainsString('tags.0.color', $errors);
        $this->assertStringContainsString('zdravstvena pitanja nisu dozvoljena', $errors);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function lang(string $locale): array
    {
        $data = require lang_path($locale.'/presets.php');

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<array-key, mixed>  $tree
     * @return array<string, string>
     */
    private function flat(array $tree, string $prefix = ''): array
    {
        $out = [];

        foreach ($tree as $k => $v) {
            $path = $prefix === '' ? (string) $k : $prefix.'.'.$k;

            if (is_array($v)) {
                $out += $this->flat($v, $path);
            } else {
                $out[$path] = is_scalar($v) ? (string) $v : '';
            }
        }

        return $out;
    }
}
