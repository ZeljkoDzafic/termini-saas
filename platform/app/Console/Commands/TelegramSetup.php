<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Jedan korak umjesto rucnog curl-a iz NOTIFICATIONS-SETUP.md: provjeri token (getMe), uporedi
 * ime bota sa TELEGRAM_BOT_USERNAME (inace deep-link vodi na pogresnog bota), registruj webhook
 * sa secret_token-om i ispisi stanje (getWebhookInfo). Idempotentno: ponovno pokretanje samo
 * ponovo postavi isti webhook.
 *
 * Token se NIKAD ne ispisuje (AGENTS.md pravilo 7); ispisuje se samo ime bota i URL webhooka.
 */
final class TelegramSetup extends Command
{
    protected $signature = 'notifications:telegram-setup
        {--url= : Javni HTTPS URL webhooka (zadano: route("webhooks.telegram") iz APP_URL)}
        {--check : Samo provjeri token i stanje webhooka, ne mijenjaj nista}';

    protected $description = 'Provjerava Telegram bota i registruje opt-in webhook (setWebhook sa secret_token)';

    public function handle(): int
    {
        $token = trim(self::str(config('notifications.channels.telegram.bot_token')));
        $secret = trim(self::str(config('notifications.channels.telegram.webhook_secret')));
        $username = ltrim(trim(self::str(config('notifications.channels.telegram.bot_username'))), '@');
        $base = rtrim(self::str(config('notifications.channels.telegram.base_url')), '/');

        if ($token === '') {
            $this->error('TELEGRAM_BOT_TOKEN nije postavljen (BotFather -> /newbot).');

            return self::FAILURE;
        }

        $me = $this->callBot($base, $token, 'getMe');

        if ($me === null || data_get($me->json(), 'ok') !== true) {
            $this->error('Telegram odbija token (getMe). Provjeri TELEGRAM_BOT_TOKEN.');

            return self::FAILURE;
        }

        $actual = self::str(data_get($me->json(), 'result.username', ''));
        $this->info('Bot: @'.$actual);

        if ($username === '') {
            $this->warn("TELEGRAM_BOT_USERNAME nije postavljen; postavi ga na {$actual} da bi opt-in linkovi radili.");
        } elseif (strcasecmp($username, $actual) !== 0) {
            $this->error("TELEGRAM_BOT_USERNAME={$username}, a token pripada botu @{$actual}. Linkovi bi vodili na pogresnog bota.");

            return self::FAILURE;
        }

        if (! $this->option('check')) {
            if (preg_match('/^[A-Za-z0-9_-]{16,256}$/', $secret) !== 1) {
                $this->error('TELEGRAM_WEBHOOK_SECRET mora imati najmanje 16 znakova (A-Z, a-z, 0-9, _ i -). Npr: php -r "echo bin2hex(random_bytes(24));"');

                return self::FAILURE;
            }

            $url = (string) ($this->option('url') ?: route('webhooks.telegram'));

            if (! str_starts_with($url, 'https://')) {
                $this->error("Telegram prihvata samo HTTPS webhook, a URL je {$url}. Postavi APP_URL ili --url.");

                return self::FAILURE;
            }

            $set = $this->callBot($base, $token, 'setWebhook', [
                'url' => $url,
                'secret_token' => $secret,
                'allowed_updates' => ['message'],
                'drop_pending_updates' => true,
            ]);

            if ($set === null || data_get($set->json(), 'ok') !== true) {
                $this->error('setWebhook nije uspio: '.self::str(data_get($set?->json(), 'description', 'nema odgovora')));

                return self::FAILURE;
            }

            $this->info("Webhook postavljen: {$url}");
        }

        $info = $this->callBot($base, $token, 'getWebhookInfo');
        $this->table(['Stavka', 'Vrijednost'], [
            ['Webhook URL', self::str(data_get($info?->json(), 'result.url', '')) ?: '(nije postavljen)'],
            ['Updatei na cekanju', self::str(data_get($info?->json(), 'result.pending_update_count', 0))],
            ['Zadnja greska', self::str(data_get($info?->json(), 'result.last_error_message', '')) ?: '-'],
            ['Slanje (TELEGRAM_ENABLED)', config('notifications.channels.telegram.enabled') ? 'ukljuceno' : 'ISKLJUCENO'],
        ]);

        if (! config('notifications.channels.telegram.enabled')) {
            $this->warn('Opt-in radi, ali podsjetnici se ne salju dok TELEGRAM_ENABLED nije true.');
        }

        $this->line('Probni link za pacijenta: php artisan notifications:opt-in-link <patient_identity_id> --channel=telegram');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function callBot(string $base, string $token, string $method, array $payload = []): ?Response
    {
        try {
            return Http::timeout(10)->acceptJson()->asJson()->post("{$base}/bot{$token}/{$method}", $payload);
        } catch (\Throwable) {
            // Poruka izuzetka moze sadrzati URL sa tokenom, zato se ne prosljedjuje.
            return null;
        }
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
