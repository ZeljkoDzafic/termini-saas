<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 10 — notification_log.channel CHECK constraint.
enum NotificationChannel: string
{
    case Sms = 'sms';
    case Email = 'email';
    case Whatsapp = 'whatsapp';
    case Viber = 'viber';
    case Telegram = 'telegram';
    case Push = 'push';
    // Signal je razmatran i ODBACEN (produktna odluka 2026-08-03): nema zvanican business API,
    // jedini put je self-hostan signal-cli sa dedicated brojem, a Signal ToS je restriktivan
    // prema automatizovanom/komercijalnom slanju. Ne dodavati bez pravnog pregleda.

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Messaging aplikacije (OTT) vs klasicni kanali. U regionu OTT kanali imaju vecu penetraciju
     * i drasticno nizu cijenu po poruci od SMS-a, pa je kaskada "OTT prvo, SMS kao fallback"
     * produktna odluka (2026-08-03), ne tehnicki detalj — vidi App\Domain\Notifications.
     */
    public function isOverTheTop(): bool
    {
        return match ($this) {
            self::Whatsapp, self::Viber, self::Telegram => true,
            self::Sms, self::Email, self::Push => false,
        };
    }
}
