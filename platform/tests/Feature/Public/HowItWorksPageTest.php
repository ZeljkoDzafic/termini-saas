<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Http\Middleware\VideoEmbedCsp;
use App\View\Components\VideoEmbed;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class HowItWorksPageTest extends TestCase
{
    private const array LOCALES = ['sr', 'sr-Cyrl', 'bs', 'hr', 'sl', 'mk', 'en'];

    /** @return array<string, array{string}> */
    public static function locales(): array
    {
        return array_combine(self::LOCALES, array_map(fn (string $l): array => [$l], self::LOCALES));
    }

    private function page(string $locale = 'sr'): \Illuminate\Testing\TestResponse
    {
        return $this->withSession(['ui_locale' => $locale])->get('/kako-radi');
    }

    /** @return list<string> */
    private function csp(\Illuminate\Testing\TestResponse $r): array
    {
        return array_values(array_map('strval', (array) $r->headers->all('content-security-policy')));
    }

    #[Test]
    #[DataProvider('locales')]
    public function page_renders_in_every_locale(string $locale): void
    {
        $r = $this->page($locale)->assertOk();
        $html = (string) $r->getContent();

        $this->assertStringContainsString(html_entity_decode(__('how_it_works.meta_title', ['brand' => config('app.name')], $locale)), html_entity_decode($html));
        $this->assertStringContainsString('rel="canonical" href="'.route('how-it-works').'"', $html);
        $this->assertStringContainsString('property="og:image"', $html);
        $this->assertStringContainsString('name="twitter:card"', $html);
        $this->assertStringContainsString('"@type":"HowTo"', $html);
        $this->assertStringContainsString('"@type":"FAQPage"', $html);
        $this->assertSame(6, substr_count($html, 'class="hiw-shot'), 'three client screens and three business screens');
        $this->assertSame(6, substr_count($html, '<details>'), 'FAQ items');
        $this->assertDoesNotMatchRegularExpression('/how_it_works\.[a-z_.0-9]+|ui\.b2b_[a-z_0-9]+/', $html, 'missing translation key');
    }

    #[Test]
    public function every_locale_has_the_same_keys_and_sr_never_uses_cas(): void
    {
        $keys = fn (string $l, string $file): array => array_keys(Arr::dot(trans($file, [], $l)));
        foreach (['how_it_works', 'contact', 'errors'] as $file) {
            $base = $keys('sr', $file);
            foreach (self::LOCALES as $locale) {
                $this->assertSame($base, $keys($locale, $file), "{$file}: keys differ in {$locale}");
            }
        }
        $this->assertStringNotContainsStringIgnoringCase(' čas', (string) file_get_contents(lang_path('sr/how_it_works.php')));
    }

    #[Test]
    public function screenshot_and_poster_files_exist_with_declared_sizes(): void
    {
        foreach (config('how_it_works.images') as $images) {
            foreach (array_filter($images) as $image) {
                foreach ($image['widths'] ?? [1280, 640] as $w) {
                    $this->assertFileExists(public_path("brand/how-it-works/{$image['name']}-{$w}.webp"));
                }
                $largest = max($image['widths'] ?? [1280]);
                $size = getimagesize(public_path("brand/how-it-works/{$image['name']}-{$largest}.webp"));
                $this->assertSame([$image['width'], $image['height']], [$size[0], $size[1]], $image['name']);
            }
        }
        foreach (array_keys(config('how_it_works.video.ids')) as $lang) {
            $this->assertFileExists(public_path('brand/video/'.config('how_it_works.video.product')."-{$lang}-poster.jpg"));
        }
        $og = getimagesize(public_path('images/og-nadjitermin.png'));
        $this->assertSame([1200, 630], [$og[0], $og[1]]);
    }

    #[Test]
    public function without_video_no_frame_src_no_script_no_external_requests(): void
    {
        config(['how_it_works.video.ids' => []]);
        $r = $this->page()->assertOk();
        $html = (string) $r->getContent();

        $this->assertStringNotContainsString('frame-src', implode(';', $this->csp($r)));
        $this->assertStringContainsString('mv-video-soon', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('video-embed.js', $html);
        $this->assertStringNotContainsStringIgnoringCase('wistia', $html);
        $this->assertNoExternalResources($html);
    }

    #[Test]
    public function with_video_csp_allows_only_the_wistia_frame_host_and_nothing_loads_before_click(): void
    {
        $r = $this->page('sr')->assertOk();
        $html = (string) $r->getContent();
        $csp = implode(';', $this->csp($r));

        $this->assertSame(1, substr_count($csp, 'frame-src'));
        $this->assertStringContainsString('frame-src https://fast.wistia.net', $csp);
        $this->assertStringNotContainsString('script-src', $csp, 'no script-src is needed or allowed for Wistia');
        $this->assertStringContainsString("frame-ancestors 'self'", $csp, 'the existing security policy is kept');

        $this->assertStringContainsString('data-video-id="70apta5t5s"', $html);
        $this->assertStringContainsString('data-provider="wistia"', $html);
        $this->assertStringContainsString('brand/video/nadjitermin-sr-poster.jpg', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('fast.wistia.com', $html);
        $this->assertStringNotContainsString('embed/iframe', (string) preg_replace('#<noscript>.*?</noscript>#s', '', $html), 'no embed URL outside <noscript>');
        $this->assertNoExternalResources($html);
        $this->assertStringContainsString('https://fast.wistia.net/embed/iframe/', (string) file_get_contents(public_path('brand/video-embed.js')));
    }

    /** @return array<string, array{string, string}> */
    public static function localeVideo(): array
    {
        return [
            'sr' => ['sr', '70apta5t5s'], 'sr-Cyrl uses sr' => ['sr-Cyrl', '70apta5t5s'], 'bs uses sr' => ['bs', '70apta5t5s'],
            'hr uses sr' => ['hr', '70apta5t5s'], 'en' => ['en', '3jnzeij6zl'], 'sl' => ['sl', 'zea6t7v6xb'], 'mk' => ['mk', 'wcbpfup2kf'],
        ];
    }

    #[Test]
    #[DataProvider('localeVideo')]
    public function locale_selects_the_video_with_fallback_to_sr(string $locale, string $id): void
    {
        $this->page($locale)->assertOk()->assertSee('data-video-id="'.$id.'"', false);
    }

    #[Test]
    public function unmapped_locale_falls_back_to_english(): void
    {
        config(['how_it_works.video.locale_map' => ['sr' => 'sr']]);

        $this->page('mk')->assertSee('data-video-id="3jnzeij6zl"', false);
        foreach (config('how_it_works.video.ids') as $lang => $id) {
            $this->assertTrue(VideoEmbed::isValidId($id, 'wistia'), $lang);
        }
    }

    #[Test]
    public function music_credit_with_licence_link_is_shown_under_the_player(): void
    {
        $html = html_entity_decode((string) $this->page('en')->getContent());

        $this->assertStringContainsString('Music: "Wallpaper" (shortened) Kevin MacLeod (incompetech.com), <a href="https://creativecommons.org/licenses/by/4.0/"', $html);
    }

    #[Test]
    public function invalid_video_id_is_treated_as_no_video(): void
    {
        config(['how_it_works.video.ids' => ['sr' => '"><script>alert(1)</script>', 'en' => 'short']]);
        $r = $this->page()->assertOk();

        $this->assertStringNotContainsString('frame-src', implode(';', $this->csp($r)));
        $this->assertStringNotContainsString('<script>alert', (string) $r->getContent());
        $this->assertTrue(VideoEmbed::isValidId('us4f7lxz9l', 'wistia'));
        $this->assertFalse(VideoEmbed::isValidId('US4F7LXZ9L', 'wistia'));
        $this->assertFalse(VideoEmbed::isValidId('abc_DEF-123', 'wistia'));
    }

    #[Test]
    public function middleware_lists_only_used_providers_and_extends_existing_policy(): void
    {
        $run = function (array $used, ?string $existing): ?string {
            $request = Request::create('/x');
            $request->attributes->set(VideoEmbedCsp::ATTRIBUTE, $used);

            return (new VideoEmbedCsp)->handle($request, function () use ($existing) {
                $response = new Response('ok');
                if ($existing !== null) {
                    $response->headers->set('Content-Security-Policy', $existing);
                }

                return $response;
            })->headers->get('Content-Security-Policy');
        };

        $this->assertSame('frame-src https://www.youtube-nocookie.com https://fast.wistia.net', $run(['youtube' => true, 'wistia' => true], null));
        $this->assertSame("default-src 'self'; frame-src https://fast.wistia.net", $run(['wistia' => true], "default-src 'self';"));
        $this->assertSame("frame-src 'none'", $run(['wistia' => true], "frame-src 'none'"));
        $this->assertNull($run([], null));
    }

    #[Test]
    public function other_pages_never_get_the_frame_src(): void
    {
        $this->assertStringNotContainsString('frame-src', implode(';', $this->csp($this->get('/')->assertOk())));
        $this->assertStringNotContainsString('frame-src', implode(';', $this->csp($this->get('/za-biznise')->assertOk())));
    }

    #[Test]
    public function sitemap_and_navigation_list_the_pages(): void
    {
        $sitemap = (string) $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>'.route('how-it-works').'</loc>', $sitemap);
        $this->assertStringContainsString('<loc>'.route('contact').'</loc>', $sitemap);

        $home = (string) $this->get('/')->assertOk()->getContent();
        $this->assertGreaterThanOrEqual(2, substr_count($home, 'href="'.route('how-it-works').'"'), 'nav and footer link');
    }

    #[Test]
    public function home_page_has_structured_data_and_no_offer(): void
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('"@type":"Organization"', $html);
        $this->assertStringContainsString('"@type":"SoftwareApplication"', $html);
        $this->assertStringNotContainsString('"Offer"', $html);
    }

    private function assertNoExternalResources(string $html): void
    {
        preg_match_all('/<(?:img|script|link|iframe|source)\b[^>]*\b(?:src|href|srcset)="(https?:\/\/[^"]+)"/i', $html, $m);
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
        foreach ($m[1] as $u) {
            if (str_contains($u, 'rel="canonical"')) {
                continue;
            }
            $this->assertSame($host, parse_url($u, PHP_URL_HOST), "external resource: {$u}");
        }
    }
}
