<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Spec 002 PX-I4 — panel platforme: isti kljucevi u svih 7 jezika i bez fiksnog teksta.
 */
final class PlatformLocaleParityTest extends TestCase
{
    private const array LOCALES = ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'];

    public function test_every_locale_has_identical_platform_keys(): void
    {
        /** @var array<string, string> $reference */
        $reference = require lang_path('sr/platform.php');

        foreach (self::LOCALES as $locale) {
            /** @var array<string, string> $lines */
            $lines = require lang_path($locale.'/platform.php');
            $this->assertSame(array_keys($reference), array_keys($lines), $locale);

            foreach ($lines as $key => $value) {
                $this->assertNotSame('', trim($value), "{$locale}.{$key}");
            }
        }
    }

    public function test_every_platform_key_used_in_code_exists(): void
    {
        /** @var array<string, string> $reference */
        $reference = require lang_path('sr/platform.php');

        foreach ((new Finder)->files()->in(app_path('Filament/Platform'))->name('*.php') as $file) {
            preg_match_all("/'platform\\.([a-z0-9_]+)'/", $file->getContents(), $m);

            foreach ($m[1] as $key) {
                $this->assertArrayHasKey($key, $reference, $file->getRelativePathname());
            }

            $this->assertDoesNotMatchRegularExpression("/->(?:label|heading|helperText|title|description)\\(\\s*'[^']*[A-Za-zČĆŽŠĐčćžšđ]{2}/u", $file->getContents(), $file->getRelativePathname());
        }
    }
}
