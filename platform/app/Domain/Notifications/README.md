# Notifications adapters (starter)

Kopirano i prilagođeno iz `dental-saas` kao provjerena baza.

## Šta postoji
- Kanali: `TelegramChannel`, `ViberChannel`, `WhatsAppChannel`, `SmsChannel` (Infobip), `NullMessagingChannel`.
- Interfejs: `MessagingChannel` + `MessageDispatchReference` + `OutboundMessage`.
- Config: `platform/config/notifications.php` (env-driven, fail-closed bez kredencijala).
- Webhook kontroleri: Telegram, Viber, Infobip delivery report.
- Enum: `NotificationChannel`, `NotificationStatus`, `ChannelIdentityProvider`.

## Šta treba doraditi za Termini domen
- Napraviti `BookingReminderService` (umjesto dental AppointmentReminderService).
- Povezati `DeliveryReceiptRecorder` sa `notification_logs` tabelom.
- Implementirati Opt-in servis za `ClientChannelIdentity` model/migraciju.
- Dodati rute u `routes/api.php` / webhooks fajl.
- Dodati DPA/opt-in pravila prije produkcije.

## Pravilo
Bez konfigurisanog kanala ne smije ići vanjski HTTP poziv. Tajne samo iz env-a.
