<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\NotificationChannel;
use Carbon\CarbonImmutable;

/**
 * Rezultat slanja jednog podsjetnika kroz ReminderChannel — identifikator poruke kod provajdera
 * i vrijeme slanja. Isti obrazac kao App\Domain\Billing\FiscalReceiptReference: namjerno ne nosi
 * sadrzaj poruke niti ijedan licni/klinicki podatak (AGENTS.md pravilo 7, T1204) — samo ono sto
 * je potrebno da se slanje kasnije identifikuje kod provajdera.
 *
 * `deliveredChannel` postoji zbog kaskadnog slanja (App\Domain\Notifications\ChannelCascade):
 * implementacija koja probava vise kanala (telegram -> viber -> whatsapp -> sms) mora moci reci
 * KOJI je kanal stvarno uspio, da notification_log ne nosi kanal koji je bio samo zahtjev.
 * `null` znaci "kanal je isti kao zatrazeni" i to je slucaj za svaku jednokanalnu implementaciju
 * (NullReminderChannel), pa je parametar opcion i dodavanje je bilo unazad kompatibilno.
 * Kanal je metapodatak, ne sadrzaj — upis u notification_log.channel je i dalje dozvoljen (T1204).
 */
final readonly class ReminderDispatchReference
{
    public function __construct(
        public string $providerMessageId,
        public CarbonImmutable $sentAt,
        public ?NotificationChannel $deliveredChannel = null,
    ) {}
}
