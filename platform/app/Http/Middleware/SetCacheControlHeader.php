<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * tasks.md T806 / docs/agents/RECIPES.md "Recept: novi javni endpoint" tacka 3: svaki javni
 * endpoint MORA eksplicitno navesti svoju keš politiku, ne osloniti se na odsustvo zaglavlja.
 * `public, max-age=60` je namjeran izuzetak od `no-store` pravila, dozvoljen SAMO za odgovore
 * koji sadrže isključivo već `public_listed`/`published` podatke (direktorijum, javni profil) —
 * `/public/emergency/nearby` namjerno dobija `no-store` (dežurstvo se mijenja češće nego 60s
 * keš dozvoljava, i pogrešno keširan "trenutno dežuran" status je sigurnosni rizik, ne UX detalj).
 *
 * `...$directives` (varijadicno), NE jedan `string $value` — Laravel middleware parametri iz
 * rute (`cache.control:public, max-age=60`) se dijele po ZAREZU u više argumenata (dokumentovano
 * Laravel ponašanje), pa bi jedan `string $value` parametar tiho primio samo "public", odbacujuci
 * "max-age=60" kao neiskoriscen drugi argument — otkriveno testom, ne pretpostavkom.
 */
final class SetCacheControlHeader
{
    public function handle(Request $request, Closure $next, string ...$directives): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('Cache-Control', implode(', ', array_map('trim', $directives)));

        return $response;
    }
}
