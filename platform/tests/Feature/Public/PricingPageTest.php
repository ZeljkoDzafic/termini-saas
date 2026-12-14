<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Filament\Platform\Widgets\PricingOverviewWidget;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PricingPageTest extends TestCase
{
    use DatabaseTransactions;

    private const LOCALES = ['sr', 'sr-Cyrl', 'bs', 'hr', 'sl', 'mk', 'en'];

    /** @return array<string, array{string}> */
    public static function locales(): array
    {
        return array_combine(self::LOCALES, array_map(static fn (string $l): array => [$l], self::LOCALES));
    }

    private function page(string $locale = 'sr'): string
    {
        return (string) $this->withSession(['ui_locale' => $locale])->get('/cijene')->assertOk()->getContent();
    }

    #[Test]
    #[DataProvider('locales')]
    public function page_renders_in_every_locale_with_seo_meta_and_decided_prices(string $locale): void
    {
        $html = $this->page($locale);

        $this->assertStringContainsString('rel="canonical" href="'.route('pricing').'"', $html);
        $this->assertStringContainsString('property="og:title"', $html);
        $this->assertStringContainsString(__('pricing.meta_title', [], $locale), html_entity_decode($html));
        $this->assertStringContainsString(__('pricing.tax_note', [], $locale), html_entity_decode($html));
        $this->assertSame(3, substr_count($html, '"@type":"Offer"'), 'decided prices produce Offer data for the locale currency');
        $this->assertDoesNotMatchRegularExpression('/(?<![\/\w])(ui|pricing)\.(b2b_[a-z_0-9]+|on_request|pending|tax_note)/', $html, 'missing translation key');
    }

    #[Test]
    public function decided_prices_are_unchanged_and_come_from_config(): void
    {
        $html = $this->page('bs');

        foreach (['25', '49', '89'] as $amount) {
            $this->assertMatchesRegularExpression('#>'.$amount.'</span> <span[^>]*>KM</span>#', $html);
        }
        $this->assertSame(25, config('pricing.plans.start.price.BAM'));
        $this->assertSame(49, config('pricing.plans.pro.price.BAM'));
        $this->assertSame(89, config('pricing.plans.business.price.BAM'));
        $this->assertSame(25, config('pricing.plans.business.extra_location.BAM'));
        $this->assertStringContainsString(__('ui.b2b_plan_more_locations', ['price' => '25 KM'], 'bs'), $html);
        $this->assertStringContainsString('Najčešći izbor', $this->page('sr'));
        $this->assertStringNotContainsString('data-testid="pricing-pending"', $html);

        config(['pricing.plans.pro.price.BAM' => 54]);
        $this->assertMatchesRegularExpression('#data-plan="pro".*?>54</span> <span[^>]*>KM</span>#s', $this->page('bs'));
    }

    #[Test]
    public function null_price_shows_on_request_and_no_number_or_offer(): void
    {
        foreach (config('pricing.plans') as $key => $plan) {
            config(['pricing.plans.'.$key.'.price' => array_map(static fn ($v) => null, $plan['price']), 'pricing.plans.'.$key.'.extra_location' => null]);
        }

        $html = $this->page();

        $this->assertStringContainsString('Cijena na upit', $html);
        $this->assertSame(12, substr_count($html, 'data-on-request'), '3 plans x 4 currencies');
        $this->assertDoesNotMatchRegularExpression('#text-6xl[^>]*>\s*\d#', $html);
        $this->assertStringNotContainsString('"@type":"Offer"', $html);
        $this->assertStringContainsString('data-testid="pricing-pending"', $html);
        $this->assertStringNotContainsString('signup', strtolower(preg_replace('#<head>.*</head>#s', '', $html) ?? ''), 'no signup CTA for a plan without a price');
    }

    #[Test]
    public function proposed_price_is_hidden_unless_publish_flag_is_on(): void
    {
        config(['pricing.plans.start.proposed' => true]);

        $hidden = $this->page('bs');
        preg_match('#data-plan="start".*?data-plan="pro"#s', $hidden, $card);
        $this->assertStringNotContainsString('tabular-nums', $card[0] ?? '', 'hidden proposed amount shows no number in its card');
        $this->assertStringContainsString('data-on-request', $hidden);

        config(['pricing.publish_proposed' => true]);
        $this->assertMatchesRegularExpression('#data-plan="start".*?>25</span> <span[^>]*>KM</span>#s', $this->page('bs'));
    }

    #[Test]
    public function schema_has_no_duplicated_sources_and_for_practices_uses_the_same_component(): void
    {
        foreach ((array) config('pricing.plans') as $plan) {
            $this->assertSame(['plan_code', 'price', 'extra_location', 'limits', 'trial_days', 'proposed'], array_keys((array) $plan));
        }
        foreach ((array) config('plans.plans') as $code => $plan) {
            $this->assertArrayNotHasKey('price', (array) $plan, "plans.php must not carry a price ({$code})");
            $this->assertArrayNotHasKey('prices', (array) $plan);
        }

        $practices = (string) $this->get('/za-biznise')->getContent();
        $this->assertStringContainsString('data-pricing', $practices);
        $this->assertSame(3, substr_count($practices, 'data-plan="'), 'for-practices renders the shared component');
    }

    #[Test]
    public function navigation_and_sitemap_link_to_pricing(): void
    {
        $home = (string) $this->get('/')->getContent();
        $this->assertGreaterThanOrEqual(2, substr_count($home, 'href="'.route('pricing').'"'), 'header and footer Cijene links');

        $sitemap = (string) $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString('<loc>'.route('pricing').'</loc>', $sitemap);
    }

    #[Test]
    public function every_locale_has_the_same_keys_and_sr_never_says_cas(): void
    {
        $keys = fn (string $l): array => array_keys(Arr::dot((array) trans('pricing', [], $l)));
        foreach (self::LOCALES as $locale) {
            $this->assertSame($keys('sr'), $keys($locale), "keys differ in {$locale}");
        }
        $this->assertStringNotContainsStringIgnoringCase(' čas', (string) file_get_contents(lang_path('sr/pricing.php')));
    }

    #[Test]
    public function admin_widget_lists_plans_with_config_prices_and_organization_counts(): void
    {
        $org = Organization::query()->create(['legal_name' => 'Cjenik Test d.o.o.', 'public_name' => 'Cjenik Test', 'country_code' => 'BA', 'status' => 'active']);
        DB::table('subscriptions')->insert(['id' => (string) Str::uuid(), 'organization_id' => $org->id, 'plan_code' => 'pro', 'status' => 'active']);
        $this->actingAs(User::query()->create(['email' => 'pr-admin-'.Str::random(6).'@example.test', 'is_platform_admin' => true]), 'web');

        $rows = collect((new PricingOverviewWidget)->getRows())->keyBy('plan_code');

        $this->assertTrue(PricingOverviewWidget::canView());
        $this->assertGreaterThanOrEqual(1, $rows['pro']['organizations']);
        $this->assertSame('49 KM', $rows['pro']['prices']['BAM']);
        $this->assertSame('25 €', $rows['pro']['prices']['EUR']);
    }
}
