<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Directory\Search\LocationNotPubliclyListedException;
use App\Domain\Directory\Search\PublicProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * T805 (`contracts/openapi.yaml` "/public/practices/{slug}"): tanak HTTP omotac oko
 * PublicProfileService — cijela logika vidljivosti (verifikacija, istekla/suspendovana
 * licenca, field-level vidljivost članova tima, sponzorisano otkrivanje) je već pokrivena
 * testovima u tests/Feature/Marketplace/PublicProfileTest.php i implementirana unutar
 * PublicProfileService; ovaj kontroler je namjerno bez ikakve dodatne poslovne odluke.
 *
 * Bez auth middleware-a — javni direktorijum endpoint, isto obrazlozenje kao
 * PracticeSearchService (anonimni, cross-tenant po definiciji).
 */
final class PracticeProfileController extends Controller
{
    public function __construct(
        private readonly PublicProfileService $publicProfileService,
    ) {}

    public function show(string $slug): JsonResponse
    {
        try {
            $profile = $this->publicProfileService->findBySlug($slug);
        } catch (LocationNotPubliclyListedException) {
            // LocationNotPubliclyListedException::class dokumentuje zasto je 404 ispravan
            // izbor i ovdje: ne otkrivamo postojanje neobjavljene/neverifikovane lokacije
            // razlikom izmedju 403 i 404.
            throw new NotFoundHttpException('Lokacija sa datim slugom nije javno dostupna.');
        }

        return response()->json($profile);
    }
}
