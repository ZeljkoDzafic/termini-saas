<?php

declare(strict_types=1);

namespace App\Support\Legal;

/**
 * Spisak podobrađivača i primalaca generisan iz STVARNO uključenih servisa u konfiguraciji.
 *
 * Nijedna stavka nije ručno upisana osim hostinga (nije vidljiv iz konfiguracije aplikacije). Kanal ili provajder
 * koji je isključen ili nema ključeve ("fail-closed", kao i u kodu koji šalje) se ne prikazuje.
 * Lokacije obrade su pretpostavke iz opšteg znanja i nose oznaku [PROVJERA] u lang/legal.php (docs/LEGAL.md).
 */
final class Subprocessors
{
    /** @var array<string, string> ključ jurisdikcije iz config/fiscalization.php => ključ u lang/legal.php */
    private const FISCAL = ['ba-fbih' => 'fiscal_fbi', 'ba-srp' => 'fiscal_rs', 'rs' => 'fiscal_serbia', 'mk' => 'fiscal_mk'];

    /** @var array<string, string> dio SMTP hosta => ključ */
    private const SMTP_HOSTS = ['brevo' => 'brevo', 'resend' => 'resend', 'mailjet' => 'mailjet', 'sendpulse' => 'sendpulse', 'mailtrap' => 'mailtrap'];

    /** @return list<array{key: string, type: string}> type: processor | authority */
    public static function active(): array
    {
        $rows = [];
        foreach ((array) config('legal.hosting', []) as $host) {
            $rows[] = ['key' => (string) $host, 'type' => 'processor'];
        }

        foreach (self::mailProviders() as $key) {
            $rows[] = ['key' => $key, 'type' => 'processor'];
        }

        foreach (['telegram', 'viber', 'whatsapp'] as $channel) {
            if (self::channelUsable($channel)) {
                $rows[] = ['key' => $channel, 'type' => 'processor'];
            }
        }

        if ((bool) config('notifications.channels.sms.enabled') && config('notifications.channels.sms.driver') === 'infobip'
            && filled(config('notifications.channels.sms.api_key'))) {
            $rows[] = ['key' => 'infobip', 'type' => 'processor'];
        }

        if ((bool) config('mobile.push_enabled')) {
            $rows[] = ['key' => 'fcm', 'type' => 'processor'];
        }

        foreach (['monri' => ['merchant_key'], 'skrill' => ['secret_word']] as $gateway => $secrets) {
            $g = (array) config("payments.gateways.{$gateway}", []);
            if (($g['enabled'] ?? false) === true && filled($g[$secrets[0]] ?? null)) {
                $rows[] = ['key' => $gateway, 'type' => 'processor'];
            }
        }

        if (filled(config('services.anthropic.key'))) {
            $rows[] = ['key' => 'anthropic', 'type' => 'processor'];
        }

        if (filled(config('sentry.dsn'))) {
            $rows[] = ['key' => 'sentry', 'type' => 'processor'];
        }

        if ((bool) config('calendar_sync.google.enabled') && filled(config('calendar_sync.google.client_id'))) {
            $rows[] = ['key' => 'google_calendar', 'type' => 'processor'];
        }

        foreach ((array) config('fiscalization.jurisdictions', []) as $code => $j) {
            if (($j['enabled'] ?? false) === true && isset(self::FISCAL[$code])) {
                $rows[] = ['key' => self::FISCAL[$code], 'type' => 'authority'];
            }
        }

        return $rows;
    }

    /** @return list<string> */
    private static function mailProviders(): array
    {
        $mailer = (string) config('mail.default');

        return match ($mailer) {
            'brevo' => filled(config('mail.mailers.brevo.key')) ? ['brevo'] : [],
            'mailgun' => filled(config('mail.mailers.mailgun.key')) ? ['mailgun'] : [],
            'sendgrid' => filled(config('mail.mailers.sendgrid.key')) ? ['sendgrid'] : [],
            'mailchimp' => filled(config('mail.mailers.mailchimp.key')) ? ['mailchimp'] : [],
            'smtp' => self::smtp(),
            default => [],
        };
    }

    /** @return list<string> */
    private static function smtp(): array
    {
        $host = strtolower((string) config('mail.mailers.smtp.host'));
        if ($host === '' || in_array($host, ['mailpit', 'localhost', '127.0.0.1'], true)) {
            return [];
        }
        foreach (self::SMTP_HOSTS as $needle => $key) {
            if (str_contains($host, $needle)) {
                return [$key];
            }
        }

        return ['smtp_other'];
    }

    private static function channelUsable(string $channel): bool
    {
        $c = (array) config("notifications.channels.{$channel}", []);
        if (! (bool) ($c['enabled'] ?? false)) {
            return false;
        }

        return match ($channel) {
            'telegram' => filled($c['bot_token'] ?? null),
            'viber' => filled($c['auth_token'] ?? null),
            'whatsapp' => filled($c['access_token'] ?? null) && filled($c['phone_number_id'] ?? null),
            default => false,
        };
    }
}
