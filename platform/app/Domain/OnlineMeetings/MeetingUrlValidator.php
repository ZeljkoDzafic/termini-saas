<?php

declare(strict_types=1);

namespace App\Domain\OnlineMeetings;

/**
 * Provjera linka video-sastanka: mora biti https, bez korisnickih podataka u URL-u, a host mora
 * odgovarati izabranom provajderu (zoom.us, meet.google.com, teams.microsoft.com/teams.live.com).
 * `jitsi` i `other` prihvataju bilo koji https host (vlastiti serveri). Sprjecava da se u polje
 * "Zoom" upise tudja stranica koja se salje klijentima.
 */
final class MeetingUrlValidator
{
    public const array PROVIDERS = ['zoom', 'meet', 'jitsi', 'teams', 'other'];

    /** @var array<string, list<string>> */
    private const array HOSTS = [
        'zoom' => ['zoom.us'],
        'meet' => ['meet.google.com'],
        'teams' => ['teams.microsoft.com', 'teams.live.com'],
    ];

    public static function isValid(string $provider, string $url): bool
    {
        if (! in_array($provider, self::PROVIDERS, true) || strlen($url) > 500) {
            return false;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $allowed = self::HOSTS[$provider] ?? null;

        if ($allowed === null) {
            return true;
        }

        $host = strtolower($parts['host']);

        foreach ($allowed as $base) {
            if ($host === $base || str_ends_with($host, '.'.$base)) {
                return true;
            }
        }

        return false;
    }
}
