<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use RuntimeException;

/**
 * Baca se kad tenant-scoped model pokusa izvrsiti upit bez postavljenog TenantContext-a.
 * Namjerno pucanje umjesto tihog vracanja praznog/svih redova (Ustav §3): propust da se
 * postavi kontekst mora biti vidljiva greska pri razvoju, ne cross-tenant curenje u produkciji.
 */
final class MissingTenantContextException extends RuntimeException {}
