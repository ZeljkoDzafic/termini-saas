<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\Pricing\PricingCatalog;
use Illuminate\Contracts\View\View;

/** Javni cjenovnik (/cijene): cijene iz config/pricing.php, ista komponenta kao na /za-ordinacije. */
final class PricingController extends Controller
{
    public function __invoke(PricingCatalog $catalog): View
    {
        return view('public.pricing', [
            'offers' => $catalog->offers($catalog->currency()),
            'anyPrice' => $catalog->hasAnyPrice(),
        ]);
    }
}
