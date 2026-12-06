<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * Sadrzaj JEDNE izlazne poruke, u oba oblika koje kanali trebaju:
 *
 *  - `text` — slobodan tekst (Telegram, Viber, SMS; WhatsApp samo unutar 24h prozora).
 *  - `templateKey` + `parameters` — sablonski oblik (WhatsApp Cloud API zahtijeva unaprijed
 *    odobren sablon za poruku koju MI iniciramo; parametri su pozicione zamjene {{1}}, {{2}}...).
 *
 * Ovaj objekat ZIVI SAMO U MEMORIJI toka slanja: nikad se ne persistuje i nikad ne ulazi u log
 * (AGENTS.md pravilo 7). U notification_log ide isključivo `templateKey` kao metapodatak, nikad
 * `text` ni `parameters` — parametri mogu sadrzavati vrijeme termina, dakle licni podatak.
 */
final readonly class OutboundMessage
{
    /**
     * @param  list<string>  $parameters  pozicione zamjene sablona ({{1}}, {{2}}, ...)
     */
    public function __construct(
        public string $templateKey,
        public string $text,
        public array $parameters = [],
    ) {}
}
