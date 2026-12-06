<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Exceptions;

use LogicException;

/**
 * Baceno kad se `send()` pozove nad kanalom kojem fali kredencijal/URL iz config/notifications.php.
 * Baca se PRIJE bilo kakvog HTTP poziva — zahtjev "bez konfiguracije nijedan kanal ne smije praviti
 * stvaran mrezni poziv" (CI/test okruzenje) je time strukturno garantovan, ne stvar discipline.
 *
 * LogicException (ne RuntimeException) jer je ovo greska konfiguracije/deploya, ne prolazan
 * problem provajdera — kaskada je tretira kao "kanal nije dostupan", ne kao "slanje palo".
 */
final class ChannelNotConfiguredException extends LogicException
{
    public static function forChannel(string $channelKey): self
    {
        return new self(sprintf(
            "Messaging kanal '%s' nije konfigurisan (vidi config/notifications.php i .env.example) — slanje je odbijeno prije mreznog poziva.",
            $channelKey,
        ));
    }
}
