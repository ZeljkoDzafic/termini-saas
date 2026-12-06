<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * Health endpoint koji cita `docker-compose*.yml` healthcheck (`curl -f http://localhost/up`) i,
 * preko njega, Coolify/Docker orkestrator (tasks.md T704).
 *
 * Postoji da bi `/up` bila definisana TACNO JEDNOM. Ranije su je registrovala dva mjesta: Laravelov
 * ugradjeni `health: '/up'` u `bootstrap/app.php` i Closure u `routes/api.php`. Dvije rute nad
 * istim URI-jem su tiha zamka — odgovara ona registrovana kasnije, pa promjena u jednoj nema
 * vidljiv efekat dok se ne otkrije da uopste postoji druga. Ugradjeni health route je uklonjen,
 * ovaj kontroler je jedini izvor.
 *
 * DEPLOYMENT.md § Coolify: "Health endpoint ne smije testirati osjetljive podatke" — zato ovdje
 * NEMA provjere baze, Redisa ni queue-a. Health check koji obara aplikaciju kad baza zakasni
 * pretvara degradaciju jednog servisa u potpun ispad (orkestrator ubija zdrave kontejnere).
 */
final class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['status' => 'ok']);
    }
}
