<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * Javna marketing/landing stranica ("šta nudimo") — routes/web.php "/". Potpuno statična,
 * anonimna, bez tenant konteksta.
 */
final class LandingPageTest extends TestCase
{
    public function test_landing_page_is_reachable_anonymously_and_shows_marketing_content(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        // Brend dolazi iz APP_NAME (commit "Brend iz APP_NAME"), ne zakucan "DentalHub".
        $response->assertSee(Config::string('app.name'));
        $response->assertSee(__('ui.landing_what_we_offer'));
        $response->assertSee('/biznisi', false);
    }

    public function test_landing_page_links_to_directory(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('/biznisi', false);
    }
}
