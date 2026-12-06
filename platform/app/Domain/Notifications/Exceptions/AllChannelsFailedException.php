<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Exceptions;

use RuntimeException;

/**
 * Kaskada je prosla kroz cijeli konfigurisani redoslijed i nijedan kanal nije uspio (ili nijedan
 * nije bio ni dostupan). NAMJERNO izuzetak, ne tih no-op: "podsjetnik nije poslat" je operativno
 * vidljiv dogadjaj (AppointmentReminderService ga upise kao status='failed' + klasa izuzetka), a
 * tiho preskakanje bi znacilo da pacijent ne dodje na termin a niko to ne zna.
 *
 * Poruka izuzetka nosi SAMO kljuceve kanala i ishode (`skipped_*`/`failed`) i klase izuzetaka —
 * nikad primaoca, tijelo odgovora ni tekst poruke (AGENTS.md pravilo 7).
 */
final class AllChannelsFailedException extends RuntimeException
{
    /**
     * @param  list<array{channel: string, outcome: string, exception: class-string<\Throwable>|null}>  $attempts
     */
    public static function afterAttempts(array $attempts): self
    {
        if ($attempts === []) {
            return new self('Nijedan messaging kanal nije konfigurisan ni ukljucen — kaskada nije imala sta probati (vidi config/notifications.php).');
        }

        $summary = [];

        foreach ($attempts as $attempt) {
            $summary[] = $attempt['exception'] === null
                ? sprintf('%s:%s', $attempt['channel'], $attempt['outcome'])
                : sprintf('%s:%s(%s)', $attempt['channel'], $attempt['outcome'], $attempt['exception']);
        }

        return new self(sprintf(
            'Nijedan messaging kanal nije uspio da posalje poruku. Redoslijed i ishodi: %s.',
            implode(', ', $summary),
        ));
    }

    public static function withoutRecipient(): self
    {
        return new self('Poruka nema primaoca — termin nije vezan na globalni identitet pacijenta, pa nema kanala za slanje.');
    }
}
