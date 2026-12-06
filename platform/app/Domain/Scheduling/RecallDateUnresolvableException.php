<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use RuntimeException;

/**
 * T1203: baca se kad se u horizontu pretrage (RecallReminderService::MAX_SEARCH_DAYS) ne moze
 * naci nijedan radni dan nakon zatvaranja — npr. lokacija bez ijednog location_opening_hours
 * reda (takva lokacija po AVAILABILITY-CLOSURES.md edge case-u ionako ne ulazi u booking).
 * Eksplicitna greska umjesto tihog vracanja neispravnog datuma.
 */
final class RecallDateUnresolvableException extends RuntimeException {}
