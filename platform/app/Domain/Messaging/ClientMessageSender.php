<?php

declare(strict_types=1);

namespace App\Domain\Messaging;

use App\Domain\Notifications\OutboundMessage;
use App\Models\PatientIdentity;

/**
 * Jedina tacka kroz koju CRM i prepiska salju poruke klijentu (rodjendanska cestitka, ponuda sa
 * liste cekanja, odgovor u prepisci, masovna obavijest). Zavisi se od interfejsa, ne od kanala:
 * produkcijska implementacija vozi postojecu messaging kaskadu (Telegram, Viber, WhatsApp, SMS uz
 * opt-in kanala), a testovi vezuju fake. Isti obrazac kao ReminderChannel.
 *
 * Implementacija MORA evidentirati ishod u notification_log (samo metapodaci, nikad tekst) i NE
 * smije baciti izuzetak zbog neuspjele isporuke: vraca false.
 */
interface ClientMessageSender
{
    /**
     * @param  string  $templateKey  metapodatak za notification_log, npr. 'birthday_greeting'
     */
    public function send(string $organizationId, PatientIdentity $patient, OutboundMessage $message, string $templateKey): bool;
}
