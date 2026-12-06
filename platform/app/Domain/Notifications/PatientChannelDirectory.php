<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Models\PatientIdentity;

/**
 * Koje messaging kanale dati pacijent UOPSTE ima — i pod kojim identifikatorom. Kaskada zavisi SAMO
 * od ovog interfejsa: kanal za koji pacijent nema (dozvoljen) identifikator se preskace BEZ
 * pokusaja, dakle bez ijednog HTTP poziva.
 *
 * Interfejs je namjerno "kanal => identifikator" mapa, a ne lista kanala: identifikator nije istog
 * oblika po kanalima (Telegram `chat_id`, Viber subscriber ID, E.164 telefon za SMS/WhatsApp), pa
 * pozivalac ne smije pretpostaviti da jedan podatak vazi za sve kanale.
 *
 * Implementacija je jedina tacka koja dekriptuje identifikatore (EncryptedBinary) — vrijednosti iz
 * ove mape se NIKAD ne loguju, ne persistuju u notification_log i ne stavljaju u tekst izuzetka
 * (AGENTS.md pravilo 7).
 */
interface PatientChannelDirectory
{
    /**
     * Dostupni (i pravno dozvoljeni) parovi kanal => identifikator primaoca. Kljucevi su vrijednosti
     * App\Enums\NotificationChannel (isti rjecnik kao MessagingChannel::key() i
     * config/notifications.php).
     *
     * Prazna mapa je legitiman rezultat: pacijent bez ijednog kanala (ili bez opt-ina) se ne
     * kontaktira, sto kaskada prijavi kao AllChannelsFailedException, nikad kao tih uspjeh.
     *
     * @return array<string, string>
     */
    public function identifiersFor(PatientIdentity $patient): array;
}
