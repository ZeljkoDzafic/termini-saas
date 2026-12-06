<?php

declare(strict_types=1);

namespace App\Domain\Marketplace;

use RuntimeException;

// `spec.md` US-09 acceptance: "samo verifikovani profili mogu biti javni."
final class UnverifiedProfileException extends RuntimeException {}
