<?php

declare(strict_types=1);

namespace Tests\Feature\Tables;

use Illuminate\Support\Arr;
use PHPUnit\Framework\TestCase;

/**
 * Spec 006: lang/<jezik>/tables.php ima isti skup kljuceva i placeholdera u svih 7 jezika; sr je latinica, sr-Cyrl cirilica.
 */
final class TablesLocaleTest extends TestCase
{
    private const array LOCALES = ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'];

    /**
     * @return array<string, string>
     */
    private function load(string $locale): array
    {
        /** @var array<string, mixed> $data */
        $data = require dirname(__DIR__, 3).'/lang/'.$locale.'/tables.php';

        $out = [];

        foreach (Arr::dot($data) as $key => $v) {
            $out[(string) $key] = is_string($v) ? $v : '';
        }

        return $out;
    }

    public function test_key_sets_and_placeholders_are_identical_and_values_not_empty(): void
    {
        $reference = $this->load('sr');
        $this->assertNotEmpty($reference);

        foreach (self::LOCALES as $locale) {
            $strings = $this->load($locale);
            $this->assertSame(array_keys($reference), array_keys($strings), $locale);

            foreach ($strings as $key => $value) {
                $this->assertNotSame('', trim($value), "{$locale}: {$key} je prazan");
                preg_match_all('/:[a-z_]+/', $reference[$key], $a);
                preg_match_all('/:[a-z_]+/', $value, $b);
                $this->assertEqualsCanonicalizing($a[0], $b[0], "{$locale}: placeholderi {$key}");
            }
        }
    }

    public function test_serbian_is_latin_and_cyrillic_variant_is_cyrillic(): void
    {
        $this->assertSame(0, preg_match('/\p{Cyrillic}/u', implode(' ', $this->load('sr'))));
        $this->assertSame(1, preg_match('/\p{Cyrillic}/u', $this->load('sr-Cyrl')['public.title']));
        $this->assertStringContainsString('Rezervacija stola', $this->load('sr')['public.title']);
    }
}
