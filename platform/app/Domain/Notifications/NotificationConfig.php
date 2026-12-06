<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * Tipizirano citanje config/notifications.php. Laravel-ov `config()` stub vraca `mixed`, pa bi
 * svaka upotreba na PHPStan level max trazila `@var` anotaciju ili cast (vidi obrazac u
 * AppointmentReminderService::sendDueReminders i TriageRules) — ovdje je taj cast napisan JEDNOM,
 * uz stvarnu provjeru tipa, umjesto desetak puta kroz kanale i kaskadu.
 *
 * Namjerno bez izuzetaka: nedostajuca ili pogresno tipizirana konfiguracija pada na default, a
 * posljedica je da kanal ostane NEKONFIGURISAN (dakle bez ijednog HTTP poziva), nikad da posalje
 * poruku na pogresno mjesto.
 */
final class NotificationConfig
{
    public static function string(string $key, string $default = ''): string
    {
        $value = config($key, $default);

        return is_string($value) ? $value : $default;
    }

    public static function int(string $key, int $default): int
    {
        $value = config($key, $default);

        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && is_numeric($value) ? (int) $value : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = config($key, $default);

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        return is_string($value) ? in_array(strtolower($value), ['1', 'true', 'on', 'yes'], true) : $default;
    }

    /**
     * @param  list<string>  $default
     * @return list<string>
     */
    public static function stringList(string $key, array $default = []): array
    {
        $value = config($key, $default);

        if (! is_array($value)) {
            return $default;
        }

        $list = [];

        foreach ($value as $item) {
            if (is_string($item) && trim($item) !== '') {
                $list[] = trim($item);
            }
        }

        return $list === [] ? $default : $list;
    }

    /**
     * @return array<string, string>
     */
    public static function stringMap(string $key): array
    {
        $value = config($key, []);

        if (! is_array($value)) {
            return [];
        }

        $map = [];

        foreach ($value as $mapKey => $mapValue) {
            if (is_string($mapKey) && is_string($mapValue)) {
                $map[$mapKey] = $mapValue;
            }
        }

        return $map;
    }
}
