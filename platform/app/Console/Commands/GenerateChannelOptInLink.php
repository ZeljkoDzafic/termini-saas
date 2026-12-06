<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Notifications\OptIn\ChannelOptInService;
use App\Enums\NotificationChannel;
use App\Models\PatientIdentity;
use Illuminate\Console\Command;

/**
 * Operativni ulaz u opt-in tok dok portal/Filament UI za ovo ne postoji: osoblje generise
 * deep-link za konkretnog pacijenta i posalje mu ga postojecim kanalom (email, SMS, usmeno QR).
 *
 * Izlaz NAMJERNO ide na konzolu a ne u log — plaintext token se ne smije logovati
 * (ChannelOptInService klasni komentar); operater ga proslijedi pacijentu i to je kraj zivota
 * tokena van baze (u bazi je samo hash).
 */
final class GenerateChannelOptInLink extends Command
{
    protected $signature = 'notifications:opt-in-link
        {patient_identity_id : UUID reda iz patient_identities}
        {--channel= : Ogranici token na jedan kanal (telegram|viber); bez opcije vazi za oba}';

    protected $description = 'Generise jednokratni opt-in deep-link (Telegram/Viber) za pacijenta';

    public function handle(ChannelOptInService $optIn): int
    {
        // Obavezan pozicioni argument bez default vrijednosti — console kernel garantuje string.
        $patient = PatientIdentity::query()->find($this->argument('patient_identity_id'));

        if ($patient === null) {
            $this->error('Nepostojeci patient_identity_id.');

            return self::FAILURE;
        }

        $channel = null;
        $channelOption = $this->option('channel');

        if (is_string($channelOption) && trim($channelOption) !== '') {
            $channel = NotificationChannel::tryFrom(strtolower(trim($channelOption)));

            if ($channel === null || ! $channel->isOverTheTop()) {
                $this->error('Nepodrzan kanal — dozvoljeno: telegram, viber.');

                return self::FAILURE;
            }
        }

        $token = $optIn->issueToken($patient, $channel);

        $ttl = config('notifications.opt_in.token_ttl_minutes');
        $this->info('Jednokratni opt-in token izdat (vazi '.(is_numeric($ttl) ? (int) $ttl : 4320).' min).');
        $this->newLine();

        $telegramLink = $optIn->telegramDeepLink($token);
        $viberLink = $optIn->viberDeepLink($token);

        if ($channel === null || $channel === NotificationChannel::Telegram) {
            $this->line('Telegram: '.($telegramLink ?? '(TELEGRAM_BOT_USERNAME nije konfigurisan — link se ne moze sastaviti)'));
        }

        if ($channel === null || $channel === NotificationChannel::Viber) {
            $this->line('Viber:    '.($viberLink ?? '(VIBER_CHAT_URI nije konfigurisan — link se ne moze sastaviti)'));
        }

        $this->newLine();
        $this->comment('Link posalji pacijentu postojecim kanalom (email/SMS/QR). Token je jednokratan.');

        return self::SUCCESS;
    }
}
