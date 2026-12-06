<?php

declare(strict_types=1);

namespace App\Domain\Marketplace;

use RuntimeException;

// `spec.md` US-09 acceptance: "recenziju ostavlja samo pacijent sa zavrsenom posjetom."
final class UnverifiedReviewException extends RuntimeException {}
