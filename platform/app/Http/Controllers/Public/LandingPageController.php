<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Directory\LandingShowcase;
use Illuminate\Contracts\View\View;

/**
 * Pocetna stranica: stvarne ordinacije i brojke iz imenika (LandingShowcase), ne staticki tekst.
 */
final class LandingPageController
{
    public function __invoke(LandingShowcase $showcase): View
    {
        return view('public.landing', ['showcase' => $showcase->get()]);
    }
}
