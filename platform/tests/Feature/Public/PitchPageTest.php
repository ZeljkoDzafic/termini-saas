<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use Tests\TestCase;

final class PitchPageTest extends TestCase
{
    public function test_hidden_pitch_page_renders_in_every_locale_with_noindex_and_prices(): void
    {
        foreach (['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'] as $locale) {
            $html = (string) $this->withSession(['ui_locale' => $locale])
                ->get('/predstavljanje')
                ->assertOk()
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
                ->assertSee(route('signup.practice'), false)
                ->getContent();

            $this->assertDoesNotMatchRegularExpression('/pitch\.[a-z_0-9]+/', $html, $locale);
        }

        $this->withSession(['ui_locale' => 'bs'])->get('/predstavljanje')->assertSee('30 KM')->assertSee('TECHNETIS');
    }

    public function test_pitch_page_is_not_linked_from_public_menu(): void
    {
        $this->get('/')->assertOk()->assertDontSee('/predstavljanje');
        $this->get('/za-ordinacije')->assertOk()->assertDontSee('/predstavljanje');
    }

    public function test_every_locale_has_the_same_pitch_keys(): void
    {
        /** @var array<string, string> $reference */
        $reference = require lang_path('bs/pitch.php');

        foreach (['sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'] as $locale) {
            /** @var array<string, string> $lines */
            $lines = require lang_path($locale.'/pitch.php');
            $this->assertSame(array_keys($reference), array_keys($lines), $locale);
        }
    }

    public function test_default_is_serbian_latin_and_link_can_carry_language(): void
    {
        // Bez izbora jezika: srpski latinica, i kad preglednik trazi engleski.
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get('/predstavljanje')
            ->assertOk()->assertSee('<html lang="sr"', false)->assertSee(__('pitch.hero_accent', [], 'sr'));

        // Jezik ostaje u adresi.
        $this->get('/predstavljanje/en')->assertOk()->assertSee('<html lang="en"', false)->assertSee(__('pitch.hero_accent', [], 'en'));
        $this->get('/predstavljanje/sr-Cyrl')->assertRedirect('/predstavljanje/sr-cyrl');
        $this->get('/predstavljanje/sr-cyrl')->assertOk()->assertSee('<html lang="sr-Cyrl"', false);

        // Birac jezika na stranici sa jezikom u adresi vraca na isti link sa novim jezikom.
        $this->from('/predstavljanje/en')->post(route('locale.store'), ['locale' => 'hr'])->assertRedirect('/predstavljanje/hr');
        $this->from('/za-ordinacije')->post(route('locale.store'), ['locale' => 'hr'])->assertRedirect('/za-ordinacije');

        $this->get('/predstavljanje/de')->assertNotFound();
    }
}
