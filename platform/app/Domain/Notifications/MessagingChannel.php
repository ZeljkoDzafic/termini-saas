<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Notifications\Exceptions\ChannelDeliveryFailedException;
use App\Domain\Notifications\Exceptions\ChannelNotConfiguredException;
use App\Enums\NotificationChannel;

/**
 * Jedan messaging kanal (Telegram, Viber, WhatsApp, SMS). Isti obrazac kao
 * App\Domain\Billing\FiscalizationAdapter i App\Domain\Notifications\Contracts\ReminderChannel: pozivalac
 * (ChannelCascade) zavisi SAMO od ovog interfejsa, nikad od konkretnog provajdera.
 *
 * Razlika prema ReminderChannel-u je namjerna i bitna: ReminderChannel prima Booking i sam
 * sastavlja tekst (interfejs kojem se potpis NE MIJENJA jer ga BookingReminderService koristi),
 * dok MessagingChannel prima gotovog primaoca i gotovu poruku i ne zna nista o terminima. Spoj tih
 * dvaju svjetova je CascadingReminderChannel, jedina klasa koja vidi oba.
 *
 * Ugovor implementacija:
 *  1. `isConfigured()` false => `send()` MORA baciti ChannelNotConfiguredException PRIJE ijednog
 *     HTTP poziva (CI/test okruzenje bez kredencijala ne smije nista poslati na internet).
 *  2. Svaki mrezni poziv ide kroz Laravel `Http` fasadu (nikad curl/file_get_contents) da bude
 *     testabilno preko Http::fake().
 *  3. Ni jedna implementacija ne smije logovati ni persistovati tekst poruke, token, chat_id ni
 *     broj telefona (AGENTS.md pravilo 7).
 */
interface MessagingChannel
{
    /**
     * Kljuc kanala u config/notifications.php i u redoslijedu kaskade (npr. 'telegram').
     * Uvijek jednak `notificationChannel()->value` — kaskada, config i notification_log time
     * koriste isti rjecnik.
     */
    public function key(): string;

    /**
     * Vrijednost koja se upisuje u notification_log.channel kad ovaj kanal uspije (CHECK constraint,
     * db/schema.sql sekcija 10).
     */
    public function notificationChannel(): NotificationChannel;

    /**
     * Ima li kanal sve kredencijale/URL-ove iz config/notifications.php. Kaskada nekonfigurisan
     * kanal preskace bez pokusaja.
     */
    public function isConfigured(): bool;

    /**
     * @param  string  $recipient  identifikator primaoca za OVAJ kanal (telefon u E.164 za
     *                             sms/viber/whatsapp, Telegram chat_id za telegram) — dobija se iz
     *                             PatientChannelDirectory i NIKAD se ne loguje
     *
     * @throws ChannelNotConfiguredException kanal nema kredencijale (bez HTTP poziva)
     * @throws ChannelDeliveryFailedException provajder je odbio ili nije prihvatio poruku
     */
    public function send(string $recipient, OutboundMessage $message): MessageDispatchReference;
}
