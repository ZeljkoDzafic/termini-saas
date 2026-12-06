<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Support\Branding\InitialsAvatarProvider;
use App\Support\Branding\PanelDesign;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Dizajn sistem (docs/design/DESIGN-SYSTEM.md) u Filament panelima: lokalni font i avatar, bez
 * ijednog zahtjeva trecoj strani, i sloj panel.css ucitan na svakoj stranici panela.
 */
final class PanelDesignTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_initials_are_derived_from_name_or_email(): void
    {
        $this->assertSame('AD', InitialsAvatarProvider::initials('Amina Demirović'));
        $this->assertSame('ŠK', InitialsAvatarProvider::initials('šefik kovač'));
        $this->assertSame('RE', InitialsAvatarProvider::initials('reception@example.test'));
        $this->assertSame('?', InitialsAvatarProvider::initials('   '));
    }

    public function test_avatar_is_inline_svg_and_escapes_the_name(): void
    {
        $uri = InitialsAvatarProvider::svgDataUri('<script> x');

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);
        $svg = (string) base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')), true);
        $this->assertStringNotContainsString('<script>', $svg);
        $this->assertStringContainsString('&lt;X', $svg);
    }

    public function test_practice_panel_page_has_no_third_party_assets_and_loads_design_layer(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        Filament::setCurrentPanel(Filament::getPanel('practice'));

        // Vite je u TestCase ugasen (withoutVite); ovdje se trazi da hook uopste postoji i da
        // stranica ne referencira nijedan vanjski host za font ili avatar.
        $html = (string) $this->withSession(['active_organization_id' => $practice['organization']->id])
            ->get('/practice')
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('ui-avatars.com', $html);
        $this->assertStringNotContainsString('fonts.bunny.net', $html);
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $html, 'Avatar korisnika mora biti lokalni SVG.');
        $this->assertFileExists(base_path(PanelDesign::STYLESHEET));
    }
}
