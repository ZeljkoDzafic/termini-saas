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

    public function test_accept_language_maps_scripts_correctly(): void
    {
        foreach (['sr', 'sr-RS', 'sr-Latn', 'sr-Latn-RS'] as $header) {
            $this->get('/', ['Accept-Language' => $header])->assertOk()->assertSee('<html lang="sr"', false)->assertSee('Šta nudimo');
        }

        foreach (['sr-Cyrl', 'sr-Cyrl-RS'] as $header) {
            $this->get('/', ['Accept-Language' => $header])->assertOk()->assertSee('<html lang="sr-Cyrl"', false)->assertSee('Шта нудимо');
        }
    }

    public function test_new_visitor_without_signal_gets_serbian_latin(): void
    {
        $this->get('/', ['Accept-Language' => ''])->assertOk()->assertSee('<html lang="sr"', false)->assertSee('Šta nudimo');
    }
}
