<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Http\Middleware\SetUiLocale;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Ručni prekidač jezika (FR-011).
 *
 * `SetUiLocale` je i ranije čitao `session('ui_locale')`, ali nijedna stranica nije imala način
 * da tu vrijednost postavi — gost je bio zaključan na `Accept-Language` svog browsera. Ovi
 * testovi drže cijeli lanac: izbor se upisuje, preživi redirect, i pobjeđuje nad zaglavljem.
 */
final class LocaleSwitcherTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_choice_overrides_browser_language(): void
    {
        // Browser traži engleski, korisnik bira srpsku ćirilicu — izbor mora pobijediti.
        $this->from('/')
            ->post('/jezik', ['locale' => 'sr-Cyrl'])
            ->assertRedirect('/');

        $this->get('/', ['Accept-Language' => 'en-US,en;q=0.9'])
            ->assertOk()
            ->assertSee('Пронађите термин', false);
    }

    public function test_default_language_is_serbian_latin(): void
    {
        // TestCase::setUp pinuje 'bs' u sesiji radi determinizma; flushSession() ga uklanja, pa se
        // mjeri stvarni default posjetioca koji nije izabrao jezik.
        $response = $this->flushSession()->get('/', ['Accept-Language' => '']);

        // Gleda se `lang` atribut, ne tekst: srpski je ijekavica, pa je ispis gotovo identican
        // bosanskom i ne bi razlikovao ta dva jezika. `lang="sr"` je jedini nedvosmislen dokaz.
        $response->assertOk()->assertSee('<html lang="sr"', false);
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        // 'de' je validan jezik USLUGE (ADR-0012) ali NIJE UI locale — validacija ga mora
        // odbiti, inace bi `app()->setLocale('de')` tiho servirao prazne prevode.
        $this->from('/')
            ->post('/jezik', ['locale' => 'de'])
            ->assertSessionHasErrors('locale');

        // Izbor se ne mijenja: ostaje jezik koji je vec bio izabran (TestCase pin 'bs').
        $this->assertSame('bs', session('ui_locale'));
    }

    public function test_choice_is_persisted_on_the_account_for_signed_in_user(): void
    {
        // `users.locale` ima prednost nad sesijom u SetUiLocale. Da se izbor ne upisuje i na
        // nalog, prijavljenom korisniku bi prekidac izgledao pokvareno: klikne jezik, stranica
        // se osvjezi, a jezik ostane isti.
        // Repo nema User factory (vidi database/factories/) — nalog se pravi direktno, kao i u
        // ostalim testovima koji trebaju perzistiran nalog.
        $user = User::query()->create([
            'email' => 'jezik-proba@example.test',
            'password_hash' => 'x',
            'locale' => 'sr',
        ]);

        $this->actingAs($user)
            ->from('/')
            ->post('/jezik', ['locale' => 'sl'])
            ->assertRedirect('/');

        $this->assertSame('sl', $user->fresh()?->locale);
    }

    public function test_every_selectable_locale_is_accepted(): void
    {
        foreach (SetUiLocale::selectable() as $locale) {
            $this->from('/')
                ->post('/jezik', ['locale' => $locale])
                ->assertSessionHasNoErrors();

            $this->assertSame($locale, session('ui_locale'));
        }
    }
}
