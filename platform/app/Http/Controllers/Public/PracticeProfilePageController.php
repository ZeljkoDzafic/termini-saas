<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Directory\Search\LocationNotPubliclyListedException;
use App\Domain\Directory\Search\PublicProfileService;
use App\Http\Controllers\Controller;
use App\Models\Location;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * HTML verzija javnog profila (T805) — isti servis kao
 * App\Http\Controllers\Public\PracticeProfileController (JSON API), samo Blade prikaz umjesto
 * JSON odgovora. Namjerno odvojen kontroler, ne dijeljena logika iznad servisa: JSON i HTML su
 * dva različita ugovora prema dva različita klijenta (openapi.yaml vs. browser).
 */
final class PracticeProfilePageController extends Controller
{
    public function __construct(private readonly PublicProfileService $publicProfileService) {}

    public function show(string $slug): View
    {
        try {
            $profile = $this->publicProfileService->findBySlug($slug);
        } catch (LocationNotPubliclyListedException) {
            throw new NotFoundHttpException;
        }

        $tableBooking = Location::withoutTenantScope()->where('public_slug', $slug)->where('public_listed', true)->where('table_booking_enabled', true)->exists();

        return view('public.practice-profile', ['profile' => $profile, 'tableBooking' => $tableBooking]);
    }
}
