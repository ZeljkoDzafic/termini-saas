<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use RuntimeException;

/**
 * Baca se kad break-glass zahtjev ne ispunjava minimalne uslove iz
 * docs/security/SECURITY-PRIVACY.md § "Break-glass" (npr. bez razloga).
 */
final class BreakGlassDeniedException extends RuntimeException {}
