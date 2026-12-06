<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_check_endpoint_returns_ok(): void
    {
        $response = $this->get('/up');

        $response->assertStatus(200);
        // Docker healthcheck (`curl -f`) gleda samo status, ali spoljni uptime monitori parsiraju
        // tijelo — zato je oblik odgovora dio ugovora, ne slucajnost.
        $response->assertExactJson(['status' => 'ok']);
    }

    public function test_up_is_registered_exactly_once(): void
    {
        // Laravelov ugradjeni `health: '/up'` (bootstrap/app.php) je ranije registrovao ISTU
        // putanju kao routes/api.php — dvije rute nad istim URI-jem, gdje odgovara ona koja je
        // registrovana kasnije. Uklonjen je; ovaj test cuva da se ne vrati.
        $matches = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => $route->uri() === 'up' && in_array('GET', $route->methods(), true));

        $this->assertCount(1, $matches, 'Putanja /up smije biti definisana tacno jednom.');
    }
}
