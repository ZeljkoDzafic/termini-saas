<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Mail\DataRequestMail;
use App\Support\Legal\LegalPages;
use App\Support\Legal\Subprocessors;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Javne pravne stranice (routes/web.php, docs/LEGAL.md): ujednačene rute, baner i noindex dok
 * LEGAL_REVIEWED nije true, sadržaj generisan iz konfiguracije (podobrađivači, kolačići).
 */
final class LegalPagesTest extends TestCase
{
    private const LOCALES = ['sr', 'bs', 'hr', 'en', 'sr-Cyrl'];

    /** @return array<string, array{string, string}> */
    public static function pages(): array
    {
        $out = [];
        foreach (self::LOCALES as $locale) {
            foreach (LegalPages::PATHS as $key => $path) {
                $out["{$locale} {$key}"] = [$locale, $path];
            }
        }

        return $out;
    }

    #[Test]
    #[DataProvider('pages')]
    public function every_page_renders_in_every_locale(string $locale, string $path): void
    {
        $html = (string) $this->withSession(['ui_locale' => $locale])->get("/{$path}")->assertOk()->getContent();

        $this->assertStringNotContainsString('legal.pages', $html, 'missing translation key');
        $this->assertStringNotContainsString('legal.sub.', $html, 'missing translation key');
        $this->assertStringNotContainsString('legal.cookies.', $html, 'missing translation key');
        $this->assertStringContainsString('rel="canonical"', $html);
        $this->assertStringContainsString('lang="'.$locale.'"', $html);
    }

    #[Test]
    public function slovenian_and_macedonian_fall_back_to_english_texts(): void
    {
        foreach (['sl', 'mk'] as $locale) {
            $this->withSession(['ui_locale' => $locale])->get('/politika-privatnosti')->assertOk()->assertSee('Privacy policy');
        }
    }

    #[Test]
    public function draft_banner_and_noindex_while_not_reviewed(): void
    {
        config(['legal.reviewed' => false]);

        foreach (LegalPages::PATHS as $path) {
            $html = (string) $this->withSession(['ui_locale' => 'sr'])->get("/{$path}")->assertOk()->getContent();
            $this->assertStringContainsString('data-legal-draft-banner', $html);
            $this->assertStringContainsString('Nacrt dokumenta, nije pravno pregledan', $html);
            $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        }
    }

    #[Test]
    public function banner_and_noindex_disappear_when_reviewed(): void
    {
        config(['legal.reviewed' => true]);

        foreach (LegalPages::PATHS as $path) {
            $html = (string) $this->get("/{$path}")->assertOk()->getContent();
            $this->assertStringNotContainsString('data-legal-draft-banner', $html);
            $this->assertStringNotContainsString('noindex', $html);
        }
    }

    #[Test]
    public function lawyer_clauses_carry_the_visible_pending_tag(): void
    {
        foreach (['terms', 'privacy', 'dpa'] as $key) {
            $this->get('/'.LegalPages::PATHS[$key])->assertSee('[ČEKA PRAVNI PREGLED]', false);
        }
    }

    #[Test]
    public function all_locales_have_the_same_keys(): void
    {
        $keys = fn (string $l) => array_keys(Arr::dot(trans('legal', [], $l)));
        $base = $keys('sr');
        foreach (self::LOCALES as $locale) {
            $this->assertSame($base, $keys($locale), "keys differ in {$locale}");
        }
    }

    #[Test]
    public function legal_links_are_in_the_footer_of_public_pages(): void
    {
        foreach (['/', '/za-biznise', '/privatnost-i-sigurnost', '/klijent/registracija', '/registracija-biznisa'] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            foreach (['uslovi-koristenja', 'politika-privatnosti', 'politika-kolacica', 'obrada-podataka', 'pravne-informacije', 'zahtjev-podataka'] as $path) {
                $this->assertStringContainsString('/'.$path, $html, "{$url} lacks link to {$path}");
            }
        }
    }

    #[Test]
    public function registration_forms_require_terms_and_link_to_the_new_pages(): void
    {
        foreach (['/klijent/registracija', '/registracija-biznisa'] as $url) {
            $this->get($url)->assertOk()->assertSee('wire:model="terms"', false)->assertSee('/uslovi-koristenja', false)->assertSee('/politika-privatnosti', false);
        }
    }

    #[Test]
    public function old_routes_redirect_permanently(): void
    {
        foreach (['/uslovi' => 'uslovi-koristenja', '/privatnost' => 'politika-privatnosti', '/kolacici' => 'politika-kolacica', '/impressum' => 'pravne-informacije'] as $old => $new) {
            $this->get($old)->assertStatus(301)->assertRedirect(url('/'.$new));
        }
    }

    #[Test]
    public function processor_list_reflects_configuration(): void
    {
        config([
            'legal.hosting' => [],
            'mail.default' => 'brevo',
            'mail.mailers.brevo.key' => 'k',
            'notifications.channels.telegram' => ['enabled' => true, 'bot_token' => 'x'],
            'notifications.channels.viber' => ['enabled' => false, 'auth_token' => 'x'],
            'notifications.channels.whatsapp' => ['enabled' => false],
            'notifications.channels.sms' => ['enabled' => false, 'driver' => 'infobip', 'api_key' => 'x'],
            'mobile.push_enabled' => false,
            'payments.gateways.monri' => ['enabled' => true, 'merchant_key' => 'x'],
            'payments.gateways.skrill' => ['enabled' => false, 'secret_word' => 'x'],
            'services.anthropic.key' => '',
            'sentry.dsn' => null,
            'calendar_sync.google.enabled' => false,
        ]);

        $keys = array_column(Subprocessors::active(), 'key');
        $this->assertSame(['brevo', 'telegram', 'monri'], $keys);

        $this->get('/obrada-podataka')->assertSee('data-processor="brevo"', false)->assertSee('data-processor="telegram"', false)
            ->assertSee('data-processor="monri"', false)->assertDontSee('data-processor="viber"', false)->assertDontSee('data-processor="skrill"', false);

        config(['services.anthropic.key' => 'k', 'notifications.channels.viber' => ['enabled' => true, 'auth_token' => 'x'], 'sentry.dsn' => 'https://x@example.test/1']);
        $this->get('/politika-privatnosti')->assertSee('data-processor="anthropic"', false)->assertSee('data-processor="viber"', false)->assertSee('data-processor="sentry"', false);
    }

    #[Test]
    public function no_mail_provider_is_listed_for_local_smtp_or_log(): void
    {
        config(['legal.hosting' => [], 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mailpit']);
        $this->assertSame([], Subprocessors::active());

        config(['mail.default' => 'log']);
        $this->assertSame([], Subprocessors::active());

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp-relay.brevo.com']);
        $this->assertSame([['key' => 'brevo', 'type' => 'processor']], Subprocessors::active());
    }

    #[Test]
    public function cookie_page_lists_actually_used_cookies_without_banner(): void
    {
        config(['session.cookie' => 'lg_test_session']);

        $this->get('/politika-kolacica')->assertOk()
            ->assertSee('lg_test_session')->assertSee('XSRF-TOKEN')
            ->assertDontSee('data-cookie-banner', false);
    }

    #[Test]
    public function imprint_shows_company_from_environment_config(): void
    {
        config(['legal.company.legal_name' => 'Test Firma d.o.o.', 'legal.company.tax_id' => '1234567890123', 'legal.company.privacy_email' => 'privacy@example.test']);

        $this->get('/pravne-informacije')->assertSee('Test Firma d.o.o.')->assertSee('1234567890123')->assertSee('privacy@example.test');
    }

    #[Test]
    public function terms_state_platform_is_not_a_service_provider(): void
    {
        $this->withSession(['ui_locale' => 'sr'])->get('/uslovi-koristenja')->assertOk()->assertSee('nije pružalac usluga koje nalazite na platformi', false);
    }

    #[Test]
    public function data_request_is_mailed_to_privacy_address_and_not_stored(): void
    {
        Mail::fake();
        config(['legal.company.privacy_email' => 'privacy@example.test']);

        $this->get('/zahtjev-podataka')->assertOk()->assertSee('data-legal-block="request-form"', false);
        $this->post('/zahtjev-podataka', ['kind' => 'access', 'name' => 'Ana', 'contact' => 'ana@example.test', 'details' => 'Molim pristup.'])
            ->assertRedirect('/zahtjev-podataka');
        Mail::assertSent(DataRequestMail::class, fn (DataRequestMail $m) => $m->hasTo('privacy@example.test') && $m->kind === 'access');
    }

    #[Test]
    public function data_request_form_is_hidden_without_privacy_address(): void
    {
        config(['legal.company.privacy_email' => null]);

        $this->get('/zahtjev-podataka')->assertOk()->assertDontSee('data-legal-block="request-form"', false);
        $this->post('/zahtjev-podataka', ['kind' => 'access', 'name' => 'Ana', 'contact' => 'ana@example.test', 'details' => 'x'])->assertNotFound();
    }

    #[Test]
    public function sitemap_lists_legal_pages_only_when_reviewed(): void
    {
        config(['legal.reviewed' => false]);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('politika-privatnosti');

        config(['legal.reviewed' => true]);
        $response = $this->get('/sitemap.xml')->assertOk();
        foreach (LegalPages::PATHS as $path) {
            $response->assertSee("/{$path}", false);
        }
    }
}
