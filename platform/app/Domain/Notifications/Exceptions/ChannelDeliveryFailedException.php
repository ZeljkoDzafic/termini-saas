<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Exceptions;

use RuntimeException;

/**
 * Slanje kroz jedan kanal je palo — ChannelCascade to evidentira i ide na sljedeci kanal.
 *
 * AGENTS.md pravilo 7 (i AppointmentReminderService koji u notification_log.error upisuje SAMO
 * klasu izuzetka): poruka ovog izuzetka NIKAD ne smije sadrzavati tijelo odgovora provajdera, broj
 * telefona, chat_id ni tekst poruke — odgovori Telegram/Viber/WhatsApp/Infobip API-ja rutinski
 * vracaju primaoca u tijelu greske. Dozvoljeni su isključivo: kljuc kanala, HTTP status i
 * provajderov kod greske.
 */
final class ChannelDeliveryFailedException extends RuntimeException
{
    public static function forHttpStatus(string $channelKey, int $status): self
    {
        return new self(sprintf(
            "Kanal '%s' je vratio HTTP status %d (tijelo odgovora se namjerno ne prenosi — moze sadrzavati primaoca).",
            $channelKey,
            $status,
        ));
    }

    public static function forProviderRejection(string $channelKey, string $providerCode): self
    {
        return new self(sprintf(
            "Kanal '%s' je odbio poruku sa kodom '%s' (HTTP 2xx, ali provajderov status nije uspjeh).",
            $channelKey,
            $providerCode,
        ));
    }

    /**
     * Mrezni sloj je pukao prije ijednog odgovora (timeout, DNS, prekinuta konekcija) ili je klijent
     * pretvorio odgovor u izuzetak.
     *
     * NAMJERNO BEZ `previous` izuzetka i bez njegove poruke: `ConnectionException` u poruci nosi
     * PUNI URL, a Telegram Bot API ima token U URL-u (`/bot{token}/sendMessage`) — proslijedjen
     * lanac izuzetaka bi token odveo u aplikacioni log pri prvom `report()`-u.
     *
     * @param  class-string<\Throwable>  $exceptionClass
     */
    public static function forTransportFailure(string $channelKey, string $exceptionClass): self
    {
        return new self(sprintf(
            "Kanal '%s' nije bio dostupan (%s) — poruka izuzetka i URL se namjerno ne prenose (URL moze sadrzavati token).",
            $channelKey,
            $exceptionClass,
        ));
    }

    public static function forMalformedResponse(string $channelKey): self
    {
        return new self(sprintf(
            "Kanal '%s' je vratio odgovor koji ne odgovara ocekivanom obliku — slanje se tretira kao neuspjelo.",
            $channelKey,
        ));
    }
}
