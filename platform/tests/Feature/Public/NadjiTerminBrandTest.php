<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use Tests\TestCase;

/**
 * Ime proizvoda je NađiTermin (nadjitermin.com): vidljivo na landingu, u manifestu, meta/OG oznakama,
 * sitemapu i robots.txt; slotovi i pločice djelatnosti su dio početne stranice.
 */
final class NadjiTerminBrandTest extends TestCase
{
    public function test_landing_shows_brand_meta_skip_link_and_category_tiles(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertIsString($html);
        $this->assertStringContainsString('NađiTermin', $html);
        $this->assertStringContainsString('<meta property="og:site_name" content="NađiTermin">', $html);
        $this->assertStringContainsString('rel="canonical"', $html);
        $this->assertStringContainsString('class="nt-skip"', $html);
        $this->assertStringContainsString('data-cat="salon"', $html);
        $this->assertStringContainsString('data-cat="pet_grooming"', $html);
        $this->assertStringContainsString('nt-slot', $html);
        $this->assertStringNotContainsString('>Termini<', $html);
    }

    public function test_manifest_uses_brand_name_and_has_maskable_icon(): void
    {
        $manifest = $this->get('/manifest.webmanifest')->assertOk()->json();

        $this->assertIsArray($manifest);
        $this->assertSame('NađiTermin', $manifest['name']);
        $icons = $manifest['icons'] ?? [];
        $this->assertIsArray($icons);
        $purposes = array_column($icons, 'purpose');
        $this->assertContains('maskable', $purposes);
    }

    public function test_sitemap_lists_public_pages(): void
    {
        $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')
            ->assertSee('/za-biznise', false)
            ->assertSee('/biznisi', false);
    }

    public function test_brand_assets_exist(): void
    {
        foreach (['icons/icon.svg', 'icons/icon-maskable-512.png', 'images/og-nadjitermin.png', 'images/nadjitermin-wordmark.svg', 'robots.txt'] as $asset) {
            $this->assertFileExists(public_path($asset));
        }
    }
}
