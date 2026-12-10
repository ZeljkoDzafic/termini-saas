<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use Tests\TestCase;

/**
 * Spec 002 PX-10 — stranica za ordinacije: renderuje se na svim jezicima, slike proizvoda postoje,
 * a cijene dolaze iz config/pricing.php (odluka vlasnika proizvoda 2026-12-05).
 */
final class ForPracticesPageTest extends TestCase
{
    public function test_page_renders_in_every_locale_with_existing_product_images(): void
    {
        foreach (['sr', 'sr-Cyrl', 'bs', 'hr', 'sl', 'mk', 'en'] as $locale) {
            $html = (string) $this->withSession(['ui_locale' => $locale])->get('/za-biznise')
                ->assertOk()
                ->assertSee(__('ui.b2b_hero_accent', [], $locale))
                ->getContent();

            $this->assertDoesNotMatchRegularExpression('/ui\.b2b_[a-z_0-9]+/', $html, $locale);
        }

        preg_match_all('#images/product/([a-z0-9-]+\.jpg)#', (string) $this->get('/za-biznise')->getContent(), $images);
        $this->assertNotEmpty($images[1]);

        foreach (array_unique($images[1]) as $image) {
            $this->assertFileExists(public_path('images/product/'.$image));
        }
    }

    public function test_pricing_comes_from_config_with_default_currency_per_locale(): void
    {
        $bs = (string) $this->withSession(['ui_locale' => 'bs'])->get('/za-biznise')->getContent();
        $this->assertStringContainsString('id="cijene"', $bs);
        foreach (['25', '49', '89'] as $amount) {
            $this->assertMatchesRegularExpression('#>'.$amount.'</span> <span[^>]*>KM</span>#', $bs);
        }
        $this->assertStringContainsString(__('ui.b2b_plan_more_locations', ['price' => '25 KM'], 'bs'), $bs);
        $this->assertStringContainsString(__('ui.b2b_trial_badge', [], 'bs'), $bs);
        $this->assertStringContainsString("cur: 'BAM'", $bs);

        $mk = (string) $this->withSession(['ui_locale' => 'mk'])->get('/za-biznise')->getContent();
        $this->assertStringContainsString("cur: 'MKD'", $mk);
        $this->assertMatchesRegularExpression('#>1\.550</span> <span[^>]*>MKD</span>#', $mk);

        $hr = (string) $this->withSession(['ui_locale' => 'hr'])->get('/za-biznise')->getContent();
        $this->assertStringContainsString("cur: 'EUR'", $hr);
        $this->assertMatchesRegularExpression('#>45</span> <span[^>]*>€</span>#', $hr);
    }

    public function test_contact_button_only_with_configured_address(): void
    {
        config(['pricing.contact_email' => null]);
        $this->get('/za-biznise')->assertDontSee('mailto:', false);

        config(['pricing.contact_email' => 'prodaja@example.test']);
        $this->get('/za-biznise')->assertSee('mailto:prodaja@example.test', false);
    }

    public function test_landing_and_header_link_to_practice_page(): void
    {
        $this->get('/')->assertOk()->assertSee('/za-biznise', false);
    }
}
