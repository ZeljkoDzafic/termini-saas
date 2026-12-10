<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * PWA manifest za javni web i za panel biznisa.
 *
 * Ranije su ovo bila dva statička fajla u `public/` sa zakucanim imenom brenda. Posljedica:
 * promjena `APP_NAME` je mijenjala sve OSIM imena pod kojim se aplikacija instalira na telefon —
 * korisnik instalira "Termini", a na home screenu mu stoji staro ime. Manifest je jedino mjesto
 * gdje se to ne vidi dok neko stvarno ne instalira PWA, pa je i najduze prezivljavalo.
 *
 * Sada se generise iz `config('app.name')`, kao i sve ostalo sto posjetilac vidi. Staticki fajlovi
 * su obrisani — da nisu, Caddy bi ih servirao prije nego zahtjev uopste dodje do Laravela.
 */
final class WebManifestController extends Controller
{
    public function public(): JsonResponse
    {
        $brand = $this->brand();

        return $this->manifest(
            name: $brand,
            shortName: $brand,
            description: __('ui.meta_description', ['brand' => $brand]),
            startUrl: '/',
            scope: '/',
        );
    }

    public function practice(): JsonResponse
    {
        $brand = $this->brand();

        return $this->manifest(
            name: $brand.' — '.__('ui.manifest_practice_suffix'),
            shortName: __('ui.manifest_practice_short'),
            description: __('ui.manifest_practice_description'),
            startUrl: '/practice',
            scope: '/practice',
        );
    }

    /** Ime brenda iz APP_NAME; `config()` vraca mixed pa se citanje radi na jednom mjestu. */
    private function brand(): string
    {
        $name = config('app.name');

        return is_string($name) ? $name : '';
    }

    private function manifest(
        string $name,
        string $shortName,
        string $description,
        string $startUrl,
        string $scope,
    ): JsonResponse {
        return response()->json([
            'name' => $name,
            'short_name' => $shortName,
            'description' => $description,
            'start_url' => $startUrl,
            'scope' => $scope,
            'display' => 'standalone',
            'background_color' => '#f7f5f2',
            'theme_color' => '#5b5bd6',
            'lang' => app()->getLocale(),
            // SVG prvi (ostar na svakoj rezoluciji), PNG kao rezerva: stariji Android launcheri
            // ignorisu SVG maskable ikonu i bez PNG-a prikazu generican bijeli krug sa slovom.
            // PNG-ovi se generisu iz istog SVG-a — vidi docs/operations/BRAND-ASSETS.md.
            'icons' => [
                [
                    'src' => '/icons/icon.svg',
                    'sizes' => 'any',
                    'type' => 'image/svg+xml',
                    'purpose' => 'any',
                ],
                [
                    'src' => '/icons/icon-192.png',
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => '/icons/icon-512.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => '/icons/icon-maskable-512.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'maskable',
                ],
            ],
        ])->header('Content-Type', 'application/manifest+json');
    }
}
