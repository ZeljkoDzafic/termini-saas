<?php

declare(strict_types=1);

namespace App\Providers;

use App\Mail\Transport\BrevoApiTransport;
use App\Mail\Transport\MailchimpTransactionalApiTransport;
use App\Mail\Transport\MailgunApiTransport;
use App\Mail\Transport\SendGridApiTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Registruje e-mail provajdere koje Laravel 12 u OVOJ instalaciji ne moze poslati sam.
 *
 * Sta je nativno dostupno bez novog composer paketa (provjereno u `vendor/`, ne po sjecanju):
 *   smtp, sendmail, mail, log, array, failover, roundrobin — rade;
 *   ses, sesv2 — rade, jer `aws/aws-sdk-php` je tu kao tranzitivna zavisnost
 *     `league/flysystem-aws-s3-v3`;
 *   mailgun, postmark — Laravel IMA metodu za njih, ali ona instancira Symfony bridge klase iz
 *     `symfony/mailgun-mailer` / `symfony/postmark-mailer`, kojih u `vendor/` NEMA (niti
 *     `symfony/http-client` koji bridge trazi) — bez `Mail::extend()` bi pukle na "Class not found";
 *   resend — trazi `resend/resend-php`, kojeg nema;
 *   sendgrid, brevo, mailchimp — nikad nisu bili ugradjeni drajveri niti imaju Symfony bridge.
 *
 * Zato cetiri imena (`mailgun`, `sendgrid`, `brevo`, `mailchimp`) idu kroz `Mail::extend()` na
 * sopstvene HTTP-API transporte iz `app/Mail/Transport/`. `MailManager::createSymfonyTransport()`
 * gleda `customCreators` PRIJE `create<Name>Transport()` metode, pa registracija ovdje pobjedjuje
 * i za `mailgun` (ime se poklapa sa Laravel-ovom metodom) — to je namjerno, ne slucajno.
 *
 * Izbor provajdera je jedna env varijabla: `MAIL_MAILER`. Kod se ne mijenja.
 *
 * Kredencijali se citaju iz `config/mail.php` `mailers.<ime>`, koji Laravel proslijedi kao `$config`
 * u closure. Zato ovdje nema `env()` poziva — `php artisan config:cache` bi ih u produkciji zamrzao
 * na null.
 */
final class MailTransportServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // boot(), ne register(): `Mail::extend()` rezolvuje MailManager iz kontejnera, a u register()
        // faza vezivanja jos nije zavrsena za sve servis providere.
        Mail::extend('mailgun', static function (array $config): TransportInterface {
            return new MailgunApiTransport(
                apiKey: self::requiredString($config, 'key', 'MAILGUN_SECRET'),
                baseUrl: self::baseUrl($config, 'https://api.eu.mailgun.net'),
                domain: self::requiredString($config, 'domain', 'MAILGUN_DOMAIN'),
                timeoutSeconds: self::timeoutSeconds($config),
            );
        });

        Mail::extend('sendgrid', static function (array $config): TransportInterface {
            return new SendGridApiTransport(
                apiKey: self::requiredString($config, 'key', 'SENDGRID_API_KEY'),
                baseUrl: self::baseUrl($config, 'https://api.sendgrid.com'),
                timeoutSeconds: self::timeoutSeconds($config),
            );
        });

        Mail::extend('brevo', static function (array $config): TransportInterface {
            return new BrevoApiTransport(
                apiKey: self::requiredString($config, 'key', 'BREVO_API_KEY'),
                baseUrl: self::baseUrl($config, 'https://api.brevo.com'),
                timeoutSeconds: self::timeoutSeconds($config),
            );
        });

        Mail::extend('mailchimp', static function (array $config): TransportInterface {
            return new MailchimpTransactionalApiTransport(
                apiKey: self::requiredString($config, 'key', 'MAILCHIMP_TRANSACTIONAL_API_KEY'),
                baseUrl: self::baseUrl($config, 'https://mandrillapp.com'),
                timeoutSeconds: self::timeoutSeconds($config),
            );
        });
    }

    /**
     * Puca odmah i sa imenom env varijable umjesto da posalje zahtjev sa praznim kljucem i dobije
     * 401 koji nikome nista ne kaze.
     *
     * @param  array<array-key, mixed>  $config
     * @return non-empty-string
     */
    private static function requiredString(array $config, string $key, string $envName): string
    {
        $value = $config[$key] ?? null;

        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException(sprintf(
                'Mail mailer [%s] nema vrijednost za [%s]; postavi %s u okruzenju (vidi .env.example).',
                is_string($config['name'] ?? null) ? $config['name'] : 'unknown',
                $key,
                $envName,
            ));
        }

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @param  non-empty-string  $default
     * @return non-empty-string
     */
    private static function baseUrl(array $config, string $default): string
    {
        $value = $config['endpoint'] ?? null;

        if (! is_string($value) || $value === '') {
            return $default;
        }

        // Podrzava i "api.eu.mailgun.net" (oblik na koji su ljudi navikli iz Laravel-ovog
        // services.mailgun.endpoint) i pun URL sa shemom.
        $normalized = str_contains($value, '://') ? $value : 'https://'.$value;
        $normalized = rtrim($normalized, '/');

        return $normalized === '' ? $default : $normalized;
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private static function timeoutSeconds(array $config): int
    {
        $value = $config['timeout'] ?? null;

        return is_numeric($value) ? max(1, (int) $value) : 15;
    }
}
