<?php

declare(strict_types=1);

namespace App\Domain\Notifications\OptIn;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\NotificationChannel;
use App\Models\ChannelOptInToken;
use App\Models\PatientChannelIdentity;
use App\Models\PatientIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Opt-in tok za messaging kanale — jedino mjesto koje SMIJE pisati u
 * `patient_channel_identities` (opt_in_at je pravni artefakt, ne UX polje).
 *
 * Tok: issueToken() napravi jednokratni token (plaintext ide pacijentu u deep-linku, u bazi je
 * samo deterministicki hash) -> pacijent klikne t.me/<bot>?start=<token> ili
 * viber://pa?chatURI=...&context=<token> -> platforma pozove nas webhook
 * (App\Http\Controllers\Webhooks\*) -> redeem() atomski potrosi token -> recordOptIn() upise
 * sifrovan identifikator + opt_in_at.
 *
 * ZASTO TOKEN, a ne telefon: Telegram chat_id i Viber subscriber ID se NE MOGU izvesti iz broja
 * telefona, a webhook update ne nosi nista cime bi se pacijent pouzdano identifikovao. Token je
 * jedina veza — i istovremeno dokaz opt-ina (pacijent je morao svjesno kliknuti link koji je
 * dobio od svoje ordinacije/portala).
 *
 * Identifikator kanala se NIKAD ne loguje (AGENTS.md pravilo 7) — log nosi samo kanal i ishod.
 */
final class ChannelOptInService
{
    /**
     * Telegram deep-link payload smije imati najvise 64 znaka [A-Za-z0-9_-] — 20 bajtova
     * entropije (40 hex znakova) staje i dovoljno je da pogadjanje ne bude izvodljivo.
     */
    private const int TOKEN_BYTES = 20;

    /**
     * Novi opt-in token za pacijenta. Vraca PLAINTEXT (jedini trenutak u kojem postoji van
     * deep-linka) — pozivalac ga ugradi u link i NE SMIJE ga logovati ni cuvati.
     *
     * Vise aktivnih tokena po pacijentu je dozvoljeno (ordinacija posalje novi link prije nego
     * stari istekne) — svaki je jednokratan, pa nema stanja "dva aktivna kanala od dva tokena".
     */
    public function issueToken(PatientIdentity $patient, ?NotificationChannel $channel = null): string
    {
        $plaintext = bin2hex(random_bytes(self::TOKEN_BYTES));

        ChannelOptInToken::create([
            'patient_identity_id' => $patient->id,
            'token_hash' => EncryptedBinary::deterministicHash($plaintext),
            'channel' => $channel?->value,
            'expires_at' => CarbonImmutable::now()->addMinutes($this->tokenTtlMinutes()),
        ]);

        return $plaintext;
    }

    /**
     * Atomski potrosi token: vrati red samo ako postoji, nije istekao i nije vec iskoristen —
     * i u istoj transakciji ga oznaci iskoristenim. lockForUpdate() zato sto Telegram/Viber
     * webhook isporuku PONAVLJAJU dok ne dobiju 200: dva konkurentna pokusaja sa istim tokenom
     * ne smiju oba proci.
     */
    public function redeem(string $plaintext): ?ChannelOptInToken
    {
        $hash = EncryptedBinary::deterministicHash($plaintext);

        return DB::transaction(static function () use ($hash): ?ChannelOptInToken {
            /** @var ChannelOptInToken|null $token */
            $token = ChannelOptInToken::query()
                ->where('token_hash', $hash)
                ->whereNull('used_at')
                ->where('expires_at', '>', CarbonImmutable::now())
                ->lockForUpdate()
                ->first();

            if ($token === null) {
                return null;
            }

            $token->used_at = CarbonImmutable::now();
            $token->save();

            return $token;
        });
    }

    /**
     * Upisi (ili zamijeni) identifikator kanala SA opt-inom — poziva se kad je opt-in dokazan
     * (Telegram /start sa vazecim tokenom; Viber conversation_started sa subscribed=true).
     * verified_at se postavlja jer je identifikator stigao OD platforme, ne rucnim unosom.
     */
    public function recordOptIn(string $patientIdentityId, NotificationChannel $channel, string $identifier): void
    {
        $this->upsertIdentity($patientIdentityId, $channel, $identifier, optIn: true);
        $this->note('opt_in_recorded', $channel);
    }

    /**
     * Upisi identifikator BEZ opt-ina (isSendable() ostaje false) — Viber conversation_started
     * sa subscribed=false: subscriber ID je poznat i vezan za pacijenta, ali slanje jos nije
     * dozvoljeno; opt-in stize kasnije kroz `subscribed` event (grantOptInByIdentifier).
     */
    public function recordIdentity(string $patientIdentityId, NotificationChannel $channel, string $identifier): void
    {
        $this->upsertIdentity($patientIdentityId, $channel, $identifier, optIn: false);
        $this->note('identity_recorded', $channel);
    }

    /**
     * Naknadni opt-in po identifikatoru (Viber `subscribed` event ne nosi context/token, samo
     * subscriber ID). Radi samo ako je identifikator vec vezan za pacijenta kroz raniji
     * conversation_started — nepoznat identifikator se ignorise (nema se za koga upisati).
     */
    public function grantOptInByIdentifier(NotificationChannel $channel, string $identifier): bool
    {
        $updated = PatientChannelIdentity::query()
            ->where('channel', $channel->value)
            ->where('identifier_hash', EncryptedBinary::deterministicHash($identifier))
            ->whereNull('opt_in_at')
            ->update(['opt_in_at' => CarbonImmutable::now()]);

        $this->note($updated > 0 ? 'opt_in_granted' : 'opt_in_grant_ignored_unknown_identifier', $channel);

        return $updated > 0;
    }

    /**
     * Povlacenje opt-ina po identifikatoru (Telegram /stop, Viber `unsubscribed`). Red se NE
     * brise — identifikator ostaje poznat sa opt_in_at NULL ("poznat, slanje zabranjeno" —
     * vidi PatientChannelIdentity::isSendable), pa kasniji ponovni opt-in ne trazi novi token
     * za identifikator koji vec imamo, a povlacenje je odmah vidljivo kaskadi.
     */
    public function revokeOptInByIdentifier(NotificationChannel $channel, string $identifier): bool
    {
        $updated = PatientChannelIdentity::query()
            ->where('channel', $channel->value)
            ->where('identifier_hash', EncryptedBinary::deterministicHash($identifier))
            ->whereNotNull('opt_in_at')
            ->update(['opt_in_at' => null]);

        $this->note($updated > 0 ? 'opt_in_revoked' : 'opt_in_revoke_ignored_unknown_identifier', $channel);

        return $updated > 0;
    }

    /**
     * Deep-link za Telegram: pacijentov klik otvori bota i posalje `/start <token>`.
     * Null kad TELEGRAM_BOT_USERNAME nije konfigurisan — pozivalac odlucuje sta prikazati.
     */
    public function telegramDeepLink(string $plaintextToken): ?string
    {
        $username = trim($this->configString('notifications.channels.telegram.bot_username'));

        return $username === '' ? null : sprintf('https://t.me/%s?start=%s', ltrim($username, '@'), $plaintextToken);
    }

    /**
     * Deep-link za Viber: otvara razgovor sa business nalogom, `context` stigne u
     * conversation_started webhook eventu.
     */
    public function viberDeepLink(string $plaintextToken): ?string
    {
        $chatUri = trim($this->configString('notifications.channels.viber.chat_uri'));

        return $chatUri === '' ? null : sprintf('viber://pa?chatURI=%s&context=%s', $chatUri, $plaintextToken);
    }

    /**
     * Link za WhatsApp: otvara razgovor sa poslovnim brojem i unaprijed upisuje token kao tekst poruke.
     * Null kad WHATSAPP_DISPLAY_NUMBER nije podesen.
     */
    public function whatsappDeepLink(string $plaintextToken): ?string
    {
        $digits = preg_replace('/\D+/', '', $this->configString('notifications.channels.whatsapp.display_number')) ?? '';

        return $digits === '' ? null : sprintf('https://wa.me/%s?text=%s', $digits, $plaintextToken);
    }

    private function upsertIdentity(string $patientIdentityId, NotificationChannel $channel, string $identifier, bool $optIn): void
    {
        PatientChannelIdentity::query()->updateOrCreate(
            ['patient_identity_id' => $patientIdentityId, 'channel' => $channel->value],
            [
                'identifier_enc' => EncryptedBinary::encrypt($identifier),
                'identifier_hash' => EncryptedBinary::deterministicHash($identifier),
                'opt_in_at' => $optIn ? CarbonImmutable::now() : null,
                'verified_at' => CarbonImmutable::now(),
            ],
        );
    }

    private function tokenTtlMinutes(): int
    {
        $ttl = config('notifications.opt_in.token_ttl_minutes');

        return is_numeric($ttl) ? max(1, (int) $ttl) : 4320;
    }

    private function configString(string $key): string
    {
        $value = config($key);

        return is_string($value) ? $value : '';
    }

    /**
     * Log NIKAD ne nosi identifikator ni token — samo kanal i ishod (AGENTS.md pravilo 7).
     */
    private function note(string $outcome, NotificationChannel $channel): void
    {
        Log::info('notifications.channel_opt_in', [
            'outcome' => $outcome,
            'channel' => $channel->value,
        ]);
    }
}
