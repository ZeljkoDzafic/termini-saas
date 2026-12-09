<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use Tests\TestCase;

/**
 * Legal stranice (routes/web.php): javne, anonimne, staticne — sadrzaj su NACRTI iz docs/legal/*
 * sa vidljivim upozorenjem dok advokat ne odobri tekstove. Test ne dira bazu.
 */
final class LegalPagesTest extends TestCase
{
    public function test_all_legal_pages_are_reachable_anonymously_with_draft_banner(): void
    {
        $pages = [
            '/uslovi' => 'Uslovi korištenja za klijente',
            '/privatnost' => 'Politika privatnosti',
            '/kolacici' => 'Politika kolačića',
            '/impressum' => 'Impressum',
        ];

        foreach ($pages as $path => $title) {
            $response = $this->get($path);

            $response->assertOk();
            $response->assertSee($title);
            // Banner "Radna verzija" MORA stajati dok advokat ne odobri tekst.
            $response->assertSee('Radna verzija');
        }
    }

    public function test_footer_links_to_legal_pages_from_landing(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('href="'.url('/uslovi').'"', false)
            ->assertSee('href="'.url('/privatnost').'"', false)
            ->assertSee('href="'.url('/kolacici').'"', false)
            ->assertSee('href="'.url('/impressum').'"', false);
    }

    public function test_terms_page_states_platform_is_not_a_service_provider(): void
    {
        // Granica odgovornosti mora biti vidljiva korisniku, ne samo u ugovoru.
        $this->get('/uslovi')->assertOk()->assertSee('nije pružalac usluga koje nalazite na platformi');
    }
}
