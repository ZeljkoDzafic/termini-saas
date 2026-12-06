<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Livewire\Public\EmergencyNearby;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Javna Livewire stranica za hitnu pomoć (routes/web.php "/hitna-intervencija",
 * App\Livewire\Public\EmergencyNearby). Ustav §8: telefon je uvijek prisutan, i to prije bilo
 * kakve pretrage — dokazano i za JSON API u Tests\Feature\Public\EmergencyNearbyEndpointTest,
 * ovaj test dokazuje isto za HTML/Livewire put.
 */
final class EmergencyPageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_emergency_page_is_reachable_anonymously(): void
    {
        $response = $this->get('/hitna-intervencija');

        $response->assertOk();
    }

    public function test_phone_is_shown_before_any_city_or_location_is_entered(): void
    {
        $component = Livewire::test(EmergencyNearby::class);

        $component->assertSee('Unesite grad ili lokaciju');
        $component->assertSeeHtml('tel:');
    }

    public function test_old_english_url_permanently_redirects(): void
    {
        $this->get('/emergency')->assertStatus(301)->assertRedirect('/hitna-intervencija');
    }
}
