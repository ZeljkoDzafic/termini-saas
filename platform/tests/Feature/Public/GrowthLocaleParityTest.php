<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use Tests\TestCase;

/**
 * lang/<locale>/growth.php (limiti, QR/kratki linkovi, CRM, recenzije, prepiska, kalendar, video)
 * ima identican skup kljuceva u svih 7 jezika, bez praznih vrijednosti i bez neprevedenih
 * (== kljuc) stringova; placeholderi (:name) moraju biti isti kao u referentnom bosanskom.
 */
final class GrowthLocaleParityTest extends TestCase
{
    /** @var list<string> */
    private const array LOCALES = ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'];

    public function test_every_locale_has_identical_keys_and_placeholders(): void
    {
        $reference = $this->flatten($this->load('bs'));
        $this->assertNotEmpty($reference);

        foreach (self::LOCALES as $locale) {
            $strings = $this->flatten($this->load($locale));

            $this->assertSame([], array_values(array_diff(array_keys($reference), array_keys($strings))), "lang/{$locale}/growth.php nema kljuceve iz lang/bs/growth.php");
            $this->assertSame([], array_values(array_diff(array_keys($strings), array_keys($reference))), "lang/{$locale}/growth.php ima kljuceve kojih nema u lang/bs/growth.php");

            foreach ($strings as $key => $value) {
                $this->assertNotSame('', trim($value), "{$locale}: growth.{$key} je prazan");
                $this->assertNotSame('growth.'.$key, $value, "{$locale}: growth.{$key} je neprevedeno");
                $this->assertSame($this->placeholders($reference[$key]), $this->placeholders($value), "{$locale}: growth.{$key} ima drugacije placeholdere");
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function load(string $locale): array
    {
        $path = lang_path($locale.'/growth.php');
        $this->assertFileExists($path);
        $data = require $path;
        $this->assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @param  array<string, mixed>  $tree
     * @return array<string, string>
     */
    private function flatten(array $tree, string $prefix = ''): array
    {
        $out = [];

        foreach ($tree as $key => $value) {
            if (is_array($value)) {
                /** @var array<string, mixed> $value */
                $out += $this->flatten($value, $prefix.$key.'.');
            } elseif (is_string($value)) {
                $out[$prefix.$key] = $value;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/:[a-z_]+/', $text, $m);
        $found = array_values(array_unique($m[0]));
        sort($found);

        return $found;
    }
}
