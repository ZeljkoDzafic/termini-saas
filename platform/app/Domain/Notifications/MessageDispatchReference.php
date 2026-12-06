<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use Carbon\CarbonImmutable;

/**
 * Rezultat slanja kroz JEDAN MessagingChannel — identifikator poruke kod provajdera i vrijeme
 * slanja. Isti obrazac (i isti minimum podataka) kao App\Domain\Notifications\MessageDispatchReference
 * i App\Domain\Billing\FiscalReceiptReference: namjerno NE nosi ni tekst poruke, ni broj telefona,
 * ni chat_id primaoca (AGENTS.md pravilo 7) — samo ono cime se slanje kasnije identifikuje kod
 * provajdera.
 *
 * Zasebna klasa (a ne direktno ReminderDispatchReference) jer messaging kanali ne znaju nista o
 * Scheduling domenu — prevod u ReminderDispatchReference radi CascadingReminderChannel, jedina
 * tacka gdje se ta dva domena spajaju.
 */
final readonly class MessageDispatchReference
{
    public function __construct(
        public string $providerMessageId,
        public CarbonImmutable $sentAt,
    ) {}
}
