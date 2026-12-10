<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use Tests\TestCase;

/**
 * Paritet 7 jezika za lang fajlove dodate u grani competitive-parity-code: identican skup kljuceva i placeholdera,
 * bez praznih vrijednosti. Novi fajl se dodaje u FILES.
 */
final class ParityLocaleFilesTest extends TestCase
{
    /** @var list<string> */
    private const array FILES = ['vtpl', 'terms', 'deposit_page', 'intake_forms', 'commissions', 'subbilling', 'privacy', 'marketing', 'portal_self', 'api_access', 'retention', 'fiscal_notice'];

    /** @var list<string> */
    private const array LOCALES = ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'];

    public function test_every_locale_has_identical_keys_and_placeholders(): void
    {
        foreach (self::FILES as $file) {
            $reference = $this->flatten($this->load('bs', $file));
            $this->assertNotSame([], $reference, "lang/bs/{$file}.php je prazan");

            foreach (self::LOCALES as $locale) {
                $strings = $this->flatten($this->load($locale, $file));
                $this->assertSame(array_keys($reference), array_keys($strings), "lang/{$locale}/{$file}.php: skup kljuceva se razlikuje");

                foreach ($strings as $key => $value) {
                    $this->assertNotSame('', trim($value), "{$locale}: {$file}.{$key} je prazan");
                    preg_match_all('/:[a-z_]+/', $reference[$key], $expected);
                    preg_match_all('/:[a-z_]+/', $value, $actual);
                    $this->assertSame($expected[0], $actual[0], "{$locale}: {$file}.{$key} placeholderi");
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function load(string $locale, string $file): array
    {
        $path = lang_path("{$locale}/{$file}.php");
        $this->assertFileExists($path);
        $data = require $path;
        $out = [];

        foreach (is_array($data) ? $data : [] as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function flatten(array $data, string $prefix = ''): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            $name = $prefix.$key;

            if (is_array($value)) {
                $nested = [];

                foreach ($value as $k => $v) {
                    $nested[(string) $k] = $v;
                }

                $out += $this->flatten($nested, $name.'.');
            } elseif (is_string($value)) {
                $out[$name] = $value;
            }
        }

        return $out;
    }
}
