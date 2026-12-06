<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\NotificationChannel;
use App\Models\PatientChannelIdentity;
use App\Models\PatientIdentity;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Kanonska implementacija PatientChannelDirectory. Dva izvora, u ovom prioritetu:
 *
 *  1. `patient_channel_identities` (migracija 0001_01_01_000016) — eksplicitan, per-kanal
 *     identifikator sa `opt_in_at`. JEDINI izvor za Telegram (`chat_id` se ne moze izvesti iz
 *     telefona — bot ne moze inicirati razgovor, pacijent mora prvi poslati `/start`) i jedini
 *     izvor za Viber (subscriber ID nije telefon, vidi ViberChannel).
 *  2. `patient_identities.contact_enc` — fallback SAMO za `sms`.
 *
 * ZASTO FALLBACK NE VAZI ZA OTT KANALE (whatsapp/viber/telegram): `contact_enc` je broj koji je
 * pacijent dao ordinaciji za kontakt i NE NOSI NIKAKAV DOKAZ OPT-INA u messaging platformu. Slanje
 * na WhatsApp/Viber/Telegram bez dokazivog opt-ina je problem i po GDPR-u (nema pravne osnove za
 * obradu kroz treceg procesora) i po ToS-u samih platformi (Meta gasi WABA racune zbog toga). Zato
 * je pravilo strukturno, ne stvar podesavanja: OTT kanal ulazi u mapu isključivo iz
 * `patient_channel_identities` I isključivo sa `opt_in_at IS NOT NULL`.
 *
 * SMS je namjerno drugaciji: transakcioni podsjetnik na broj koji je pacijent sam dao ordinaciji
 * radi lijecenja stoji na izvrsenju ugovora/neophodnosti lijecenja, ne na saglasnosti za marketing.
 * Ako se ta procjena promijeni, dovoljno je iz `PHONE_FALLBACK_CHANNELS` skloniti 'sms'.
 *
 * Fail-safe pravilo za nepoznat kljuc kanala: sve sto nije prepoznat non-OTT kanal tretira se kao
 * OTT (dakle trazi opt-in). Novi kanal ne moze slucajno naslijediti blazi rezim.
 */
final readonly class PatientChannelIdentityDirectory implements PatientChannelDirectory
{
    /**
     * Kanali koji smiju pasti na telefon iz `patient_identities.contact_enc` kad nema eksplicitnog
     * reda u `patient_channel_identities`.
     *
     * @var list<string>
     */
    private const array PHONE_FALLBACK_CHANNELS = ['sms'];

    /**
     * @return array<string, string>
     */
    public function identifiersFor(PatientIdentity $patient): array
    {
        $identifiers = [];

        /** @var list<PatientChannelIdentity> $rows */
        $rows = PatientChannelIdentity::query()
            ->where('patient_identity_id', $patient->id)
            ->get()
            ->all();

        foreach ($rows as $row) {
            $channelKey = $row->channel;

            if ($this->requiresProvenOptIn($channelKey) && ! $row->isSendable()) {
                // Identifikator postoji ali nema opt-in — kanal se tretira kao NEDOSTUPAN
                // (preskace se bez pokusaja), ne kao neuspjeh.
                $this->note('opt_in_missing', $channelKey);

                continue;
            }

            $identifier = $this->decrypt($row->identifier_enc, $channelKey);

            if ($identifier !== null) {
                $identifiers[$channelKey] = $identifier;
            }
        }

        $phone = $this->phoneFromContact($patient);

        if ($phone !== null) {
            foreach (self::PHONE_FALLBACK_CHANNELS as $channelKey) {
                $identifiers[$channelKey] ??= $phone;
            }
        }

        return $identifiers;
    }

    /**
     * OTT kanali (NotificationChannel::isOverTheTop()) traze dokaziv opt-in. Kljuc bez enum case-a
     * je nepoznat kanal i tretira se strozije (kao OTT) — vidi klasni komentar.
     */
    private function requiresProvenOptIn(string $channelKey): bool
    {
        return NotificationChannel::tryFrom($channelKey)?->isOverTheTop() ?? true;
    }

    /**
     * Telefon iz globalnog identiteta, normalizovan u E.164-ish oblik. Namjerno tolerantno prema
     * unosu (`+387 61 111 222`, `061/111-222`) jer je `contact_enc` slobodno polje koje su unijele
     * ordinacije, a ne validirano polje sa maskom.
     *
     * Vrijednost se NIKAD ne loguje ni u slucaju greske.
     */
    private function phoneFromContact(PatientIdentity $patient): ?string
    {
        $contact = $this->decrypt($patient->contact_enc, 'contact');

        if ($contact === null) {
            return null;
        }

        // Prvi token koji izgleda kao telefon — `contact_enc` moze sadrzavati i email pored broja.
        if (preg_match('/\+?\d[\d\s\-().\/]{6,}/', $contact, $matches) !== 1) {
            return null;
        }

        $raw = $matches[0];
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (strlen($digits) < 8) {
            return null;
        }

        // '+' se cuva samo ako je stvarno bio u unosu: pretvaranje lokalnog '061...' u '+061...'
        // bi napravilo NEISPRAVAN broj, a tiho pogadjanje pozivnog broja drzave je gore od
        // neuspjelog slanja (pacijent u drugoj drzavi bi dobio pogresnog primaoca).
        return str_starts_with(ltrim($raw), '+') ? '+'.$digits : $digits;
    }

    /**
     * Dekriptovanje jedne `bytea` kolone. Neuspjeh (rotiran APP_KEY, pokvarena vrijednost) NE rusi
     * cijelo slanje — kanal se samo tretira kao nedostupan, a u log ide kljuc kanala i klasa
     * izuzetka, NIKAD vrijednost ni poruka izuzetka (moze sadrzavati dio ciphertext-a).
     */
    private function decrypt(mixed $stored, string $channelKey): ?string
    {
        // `mixed`, ne `?string`: PDO pgsql vraca `bytea` kolone kao stream resurs, ne string —
        // EncryptedBinary::normalize() je jedino mjesto koje to zna rijesiti.
        $raw = EncryptedBinary::normalize($stored);

        if ($raw === null || $raw === '') {
            return null;
        }

        try {
            $plain = EncryptedBinary::decrypt($raw);
        } catch (Throwable $failure) {
            $this->note('decrypt_failed', $channelKey, $failure::class);

            return null;
        }

        return ($plain === null || trim($plain) === '') ? null : trim($plain);
    }

    /**
     * @param  class-string<Throwable>|null  $exception
     */
    private function note(string $reason, string $channelKey, ?string $exception = null): void
    {
        Log::warning('notifications.channel_identifier_unavailable', array_filter([
            'reason' => $reason,
            'channel' => $channelKey,
            'exception' => $exception,
        ], static fn (?string $value): bool => $value !== null));
    }
}
