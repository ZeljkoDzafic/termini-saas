<?php

declare(strict_types=1);

namespace App\Domain\Directory\Search;

use RuntimeException;

/**
 * DIRECTORY-GEO.md / T805: "lokacija je dostupna na public_slug samo kad je public_listed =
 * true." Http sloj (van naseg opsega) treba ovo mapirati na 404, ne na 403 — da se ne otkrije
 * postojanje neobjavljene lokacije.
 */
final class LocationNotPubliclyListedException extends RuntimeException {}
