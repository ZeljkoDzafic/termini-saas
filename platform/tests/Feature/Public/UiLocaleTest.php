<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\Directory\Languages\UiLocale;
use App\Http\Middleware\SetUiLocale;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * T1104 (FR-011) — UI locale javnog frontenda: 6 jezika (UiLocale) + 'sr-Cyrl' pismo-varijanta.
 *
 * Odvojenost users.locale od jezika USLUGE (provider_languages/location_languages, ADR-0012) je
 * vec dokazana u Tests\Feature\Directory\LanguageTest::
 * test_ui_locale_has_exactly_six_values_separate_from_spoken_language — ovdje se NE duplira;
 * ovaj test dokazuje istu granicu sa druge strane: jezik usluge (npr. 'de') NIKAD ne postaje
 * UI locale, ni preko Accept-Language zaglavlja.
 *
 * Testovi ne diraju bazu — prevodi su fajlovi, a middleware se poziva direktno nad in-memory
 * Request objektima (User se ne persistuje).
 */
final class UiLocaleTest extends TestCase
{
    /**
     * UiLocale::values() + 'sr-Cyrl'. Varijanta pisma nije sedmi jezik — enum ostaje na 6.
     *
     * @var list<string>
     */
    private const array SUPPORTED_LOCALES = ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'];

    public function test_every_supported_locale_has_ui_file_with_identical_key_set(): void
    {
        $referencePath = lang_path('bs/ui.php');
        $this->assertFileExists($referencePath);

        /** @var array<string, string> $reference */
        $reference = require $referencePath;
        $referenceKeys = array_keys($reference);
        sort($referenceKeys);

        $this->assertNotEmpty($referenceKeys);

        foreach (self::SUPPORTED_LOCALES as $locale) {
            $path = lang_path($locale.'/ui.php');
            $this->assertFileExists($path, "lang/{$locale}/ui.php mora postojati (T1104).");

            /** @var array<string, string> $translations */
            $translations = require $path;
            $keys = array_keys($translations);
            sort($keys);

            $this->assertSame(
                $referenceKeys,
                $keys,
                "lang/{$locale}/ui.php mora imati identican skup kljuceva kao lang/bs/ui.php.",
            );

            foreach ($translations as $key => $value) {
                $this->assertNotSame('', trim($value), "Prevod '{$key}' u lang/{$locale}/ui.php ne smije biti prazan.");
            }
        }
    }

    public function test_supported_set_is_ui_locale_enum_plus_serbian_cyrillic_variant(): void
    {
        $expected = [...UiLocale::values(), SetUiLocale::SERBIAN_CYRILLIC];
        sort($expected);

        $actual = self::SUPPORTED_LOCALES;
        sort($actual);

        $this->assertSame($expected, $actual);
    }

    public function test_serbian_cyrillic_returns_cyrillic_and_serbian_latin_returns_latin_for_same_key(): void
    {
        app()->setLocale('sr');
        $latin = __('ui.opening_hours');

        app()->setLocale('sr-Cyrl');
        $cyrillic = __('ui.opening_hours');

        // Ijekavica (odluka 2026-08-15): "vrijeme"/"вријеме", ne ekavsko "vreme"/"време".
        $this->assertSame('Radno vrijeme', $latin);
        $this->assertSame('Радно вријеме', $cyrillic);
        $this->assertDoesNotMatchRegularExpression('/\p{Cyrillic}/u', $latin);
        $this->assertMatchesRegularExpression('/^[\p{Cyrillic}\s]+$/u', $cyrillic);

        // Makedonski je iskljucivo cirilica — isti kljuc mora biti cirilican i na mk.
        app()->setLocale('mk');
        $this->assertMatchesRegularExpression('/^[\p{Cyrillic}\s]+$/u', __('ui.opening_hours'));
    }

    public function test_public_page_renders_translated_strings_when_locale_changes(): void
    {
        // Locale se vozi kroz STVARNI signal (Accept-Language header, kroz SetUiLocale
        // middleware), ne kroz app()->setLocale() prije zahtjeva — middleware locale
        // razrjesava po zahtjevu, pa bi ga rucni setLocale() svakako pregazio. Napomena:
        // goli $this->get('/') NIJE "bez signala" — Symfony Request::create() podrazumijevano
        // ubacuje 'Accept-Language: en-us,en;q=0.5' (fallback bez signala dokazuje
        // test_middleware_falls_back_to_bosnian_without_any_signal).
        $this->get('/', ['Accept-Language' => 'bs'])->assertOk()->assertSee('Šta nudimo');

        $this->get('/', ['Accept-Language' => 'hr'])->assertOk()->assertSee('Što nudimo')->assertDontSee('Šta nudimo');

        $this->get('/', ['Accept-Language' => 'en'])->assertOk()->assertSee('What we offer');

        $this->get('/', ['Accept-Language' => 'sr-Cyrl'])->assertOk()->assertSee('Шта нудимо');
    }

    public function test_middleware_prefers_authenticated_user_locale(): void
    {
        $user = new User(['locale' => 'sl']);

        $request = Request::create('/ordinacije');
        $request->setUserResolver(static fn (): User => $user);

        $this->runMiddleware($request);

        $this->assertSame('sl', app()->getLocale());
    }

    public function test_middleware_uses_session_choice_for_guests(): void
    {
        $session = new Store('testing', new ArraySessionHandler(60));
        $session->put('ui_locale', 'sr-Cyrl');

        $request = Request::create('/ordinacije');
        $request->setLaravelSession($session);

        $this->runMiddleware($request);

        $this->assertSame('sr-Cyrl', app()->getLocale());
    }

    public function test_middleware_uses_accept_language_for_guests(): void
    {
        $request = Request::create('/ordinacije');
        $request->headers->set('Accept-Language', 'mk-MK,mk;q=0.9,en;q=0.5');

        $this->runMiddleware($request);

        $this->assertSame('mk', app()->getLocale());
    }

    public function test_middleware_never_promotes_service_language_to_ui_locale(): void
    {
        // 'de' je validan jezik USLUGE (provider_languages/location_languages, ADR-0012),
        // ali NIJE UI locale — Accept-Language sa samo 'de' pada na osnovni jezik, a 'de' ispred
        // 'hr' se preskace u korist prvog PODRZANOG jezika.
        $onlyGerman = Request::create('/ordinacije');
        $onlyGerman->headers->set('Accept-Language', 'de-DE,de;q=0.9');
        $this->runMiddleware($onlyGerman);
        $this->assertSame('sr', app()->getLocale());

        $germanThenCroatian = Request::create('/ordinacije');
        $germanThenCroatian->headers->set('Accept-Language', 'de-DE,de;q=0.9,hr;q=0.8');
        $this->runMiddleware($germanThenCroatian);
        $this->assertSame('hr', app()->getLocale());
    }

    public function test_middleware_falls_back_to_serbian_latin_without_any_signal(): void
    {
        // Request::create() podrazumijevano ubacuje 'Accept-Language: en-us,en;q=0.5' —
        // za scenario "bez ikakvog signala" (curl, botovi) header se mora ukloniti.
        $request = Request::create('/ordinacije');
        $request->headers->remove('Accept-Language');

        $this->runMiddleware($request);

        // Osnovni jezik platforme je srpski (latinica) — proizvodna odluka 2026-08-15. Ista
        // vrijednost mora stajati u config('app.locale') i u DEFAULT-u kolone `users.locale`
        // (migracija 0001_01_01_000023); ovaj test cuva srednju od te tri.
        $this->assertSame(SetUiLocale::FALLBACK_LOCALE, app()->getLocale());
        $this->assertSame('sr', app()->getLocale());
    }

    private function runMiddleware(Request $request): void
    {
        (new SetUiLocale)->handle($request, static fn (Request $r): Response => new Response('ok'));
    }
}
