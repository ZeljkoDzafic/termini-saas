<?php

declare(strict_types=1);

namespace App\Domain\CalendarSync;

use App\Domain\Notifications\NotificationConfig;

/**
 * Feature flag + provjera konfiguracije za Google sinhronizaciju. "Ukljuceno" znaci i da je flag
 * upaljen i da postoje OAuth kredencijali u okruzenju; inace nijedan HTTP poziv ne polazi.
 */
final class CalendarSyncFeature
{
    public static function googleEnabled(): bool
    {
        return NotificationConfig::bool('calendar_sync.google.enabled')
            && NotificationConfig::string('calendar_sync.google.client_id') !== ''
            && NotificationConfig::string('calendar_sync.google.client_secret') !== '';
    }
}
