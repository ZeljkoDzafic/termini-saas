<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Notifications\Exceptions\AllChannelsFailedException;
use App\Models\PatientIdentity;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Probava messaging kanale u konfigurisanom redoslijedu i vraca PRVI uspjeh.
 *
 * Produktna odluka (2026-08-03): OTT kanali su PRIMARNI, SMS je fallback — u regionu messaging
 * aplikacije imaju vecu penetraciju od SMS-a, a cijena po poruci je drasticno niza (Telegram je
 * besplatan). Default redoslijed je zato `telegram, viber, whatsapp, sms`, ali je cio redoslijed
 * konfigurabilan (config/notifications.php, `NOTIFICATIONS_CASCADE_ORDER`) jer ce se ekonomija po
 * zemlji mijenjati.
 *
 * Pravila, u ovom tacnom poretku:
 *  1. PRVI USPJEH ZAUSTAVLJA KASKADU — sljedeci kanali se ne zovu (nema duple poruke pacijentu).
 *  2. Kanal koji je `enabled=false` u configu se preskace bez pokusaja.
 *  3. Nekonfigurisan kanal (bez kredencijala) se preskace bez pokusaja — zato u CI/test okruzenju
 *     bez env varijabli NIJEDAN kanal ne napravi HTTP poziv.
 *  4. Kanal za koji pacijent NEMA identifikator (ili nema opt-in — vidi
 *     PatientChannelIdentityDirectory) se preskace bez pokusaja.
 *  5. Neuspjeh kanala se EVIDENTIRA (kljuc kanala + klasa izuzetka, nikad sadrzaj) i ide se na
 *     sljedeci.
 *  6. Ako nijedan ne uspije — AllChannelsFailedException. NIKAD tih no-op: "podsjetnik nije poslat"
 *     mora biti vidljivo (AppointmentReminderService ga upise kao status='failed').
 *
 * Sto ovdje NAMJERNO NE POSTOJI: upis u notification_log. Kaskada ne zna nista o terminima ni o
 * tenantu — evidenciju radi AppointmentReminderService, a kanal koji je stvarno uspio mu dolazi
 * kroz ReminderDispatchReference::$deliveredChannel (vidi CascadingReminderChannel).
 */
final readonly class ChannelCascade
{
    /**
     * Vazi kad config nije ucitan ili je prazan. Isti redoslijed kao default u
     * config/notifications.php — svjesno dupliran da kaskada ima definisano ponasanje i bez configa.
     *
     * @var list<string>
     */
    public const array DEFAULT_ORDER = ['telegram', 'viber', 'whatsapp', 'sms'];

    public function __construct(
        private PatientChannelDirectory $directory,
        private MessagingChannelRegistry $registry,
    ) {}

    /**
     * @throws AllChannelsFailedException nijedan kanal nije uspio (ni bio dostupan)
     */
    /**
     * Postoji li BAR JEDAN kanal koji je i ukljucen i konfigurisan. Pozivaocu daje da razlikuje
     * "okruzenje jos nema nijednog provajdera" (lokalno/CI/prije ugovora) od "kanali postoje ali
     * isporuka nije uspjela" — prvo nije greska, drugo jeste. Ne dira identifikatore pacijenta,
     * pa je bezbjedno pozvati prije nego se uopste zna kome se salje.
     */
    public function hasAnyUsableChannel(): bool
    {
        foreach ($this->order() as $channelKey) {
            $channel = $this->registry->get($channelKey);

            if ($channel === null || ! NotificationConfig::bool("notifications.channels.$channelKey.enabled")) {
                continue;
            }

            if ($channel->isConfigured()) {
                return true;
            }
        }

        return false;
    }

    public function dispatch(PatientIdentity $patient, OutboundMessage $message): ChannelDispatchResult
    {
        $identifiers = $this->directory->identifiersFor($patient);

        /** @var list<array{channel: string, outcome: string, exception: class-string<Throwable>|null}> $attempts */
        $attempts = [];

        foreach ($this->order() as $channelKey) {
            $channel = $this->registry->get($channelKey);

            if ($channel === null) {
                $attempts[] = self::attempt($channelKey, 'skipped_unknown_channel');

                continue;
            }

            if (! NotificationConfig::bool("notifications.channels.$channelKey.enabled")) {
                $attempts[] = self::attempt($channelKey, 'skipped_disabled');

                continue;
            }

            if (! $channel->isConfigured()) {
                $attempts[] = self::attempt($channelKey, 'skipped_not_configured');

                continue;
            }

            $recipient = $identifiers[$channelKey] ?? null;

            if ($recipient === null || $recipient === '') {
                $attempts[] = self::attempt($channelKey, 'skipped_no_identifier');

                continue;
            }

            try {
                $reference = $channel->send($recipient, $message);
            } catch (Throwable $failure) {
                $attempts[] = self::attempt($channelKey, 'failed', $failure::class);

                // Evidencija neuspjeha: SAMO kljuc kanala i klasa izuzetka. Poruka izuzetka se
                // namjerno ne loguje — odgovori messaging API-ja rutinski sadrze primaoca
                // (AGENTS.md pravilo 7).
                Log::warning('notifications.cascade.channel_failed', [
                    'channel' => $channelKey,
                    'exception' => $failure::class,
                ]);

                continue;
            }

            return new ChannelDispatchResult(
                channel: $channel->notificationChannel(),
                reference: $reference,
                attempts: [...$attempts, self::attempt($channelKey, 'sent')],
            );
        }

        Log::warning('notifications.cascade.exhausted', ['attempts' => $attempts]);

        throw AllChannelsFailedException::afterAttempts($attempts);
    }

    /**
     * @return list<string>
     */
    private function order(): array
    {
        return NotificationConfig::stringList('notifications.cascade.order', self::DEFAULT_ORDER);
    }

    /**
     * @param  class-string<Throwable>|null  $exception
     * @return array{channel: string, outcome: string, exception: class-string<Throwable>|null}
     */
    private static function attempt(string $channelKey, string $outcome, ?string $exception = null): array
    {
        return ['channel' => $channelKey, 'outcome' => $outcome, 'exception' => $exception];
    }
}
