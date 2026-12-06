<?php

declare(strict_types=1);

namespace App\Support\Authorization;

/**
 * "record_scope" faktor formule pristupa (docs/security/SECURITY-PRIVACY.md § Model pristupa).
 * Kategorija podataka koja se traži — nezavisna od role/permission provjere, tako da čak i
 * korisnik koji ima ispravnu dozvolu ne može tu dozvolu iskoristiti za pogrešnu kategoriju
 * podataka (npr. "patient.read" ne otvara klinički sadržaj — to je zaseban "clinical.read").
 */
enum RecordScope: string
{
    case Administrative = 'administrative';
    case Clinical = 'clinical';
    case Scheduling = 'scheduling';
    case Billing = 'billing';
    case Audit = 'audit';
}
