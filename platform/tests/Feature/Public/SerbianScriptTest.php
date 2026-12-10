<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Regresija: izbor "Srpski" (sr, latinica) je ucitavao cirilicu jer je lang/sr/ui.php sadrzao
 * cirilicne stringove. sr = latinica, sr-Cyrl = cirilica samo na izricit izbor.
 */
final class SerbianScriptTest extends TestCase
{
    use DatabaseTransactions;

    public function test_serbian_latin_translation_files_contain_no_cyrillic(): void
    {
        foreach (glob(lang_path('sr/*.php')) ?: [] as $file) {
            $this->assertDoesNotMatchRegularExpression('/\p{Cyrillic}/u', (string) file_get_contents($file), basename($file).' u lang/sr mora biti latinica.');
        }
    }

    public function test_explicit_latin_choice_renders_latin_not_cyrillic(): void
    {
        $this->from('/')->post('/jezik', ['locale' => 'sr'])->assertRedirect('/');

        $this->get('/', ['Accept-Language' => 'sr-Cyrl,en;q=0.5'])
            ->assertOk()
            ->assertSee('<html lang="sr"', false)
            ->assertSee('Šta nudimo')
            ->assertDontSee('Шта нудимо');
    }

    public function test_explicit_cyrillic_choice_renders_cyrillic(): void
    {
        $this->from('/')->post('/jezik', ['locale' => 'sr-Cyrl'])->assertRedirect('/');

        $this->get('/', ['Accept-Language' => 'sr'])
            ->assertOk()
            ->assertSee('<html lang="sr-Cyrl"', false)
            ->assertSee('Шта нудимо')
            ->assertDontSee('Šta nudimo');
    }

    public function test_browser_language_never_changes_the_first_language(): void
    {
        // Odluka vlasnika proizvoda 2026-12-10: jezik preglednika se ne gleda; svako ko nije
        // izabrao jezik u biracu dobija srpsku latinicu.
        foreach (['sr-Cyrl', 'sr-Cyrl-RS', 'en-US,en;q=0.9', 'hr', 'mk'] as $header) {
            $this->flushSession()->get('/', ['Accept-Language' => $header])->assertOk()->assertSee('<html lang="sr"', false)->assertSee('Šta nudimo');
        }
    }

    public function test_new_visitor_without_signal_gets_serbian_latin(): void
    {
        $this->flushSession()->get('/', ['Accept-Language' => ''])->assertOk()->assertSee('<html lang="sr"', false)->assertSee('Šta nudimo');
    }
}
