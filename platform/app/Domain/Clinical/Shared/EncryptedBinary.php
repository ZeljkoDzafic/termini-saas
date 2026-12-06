<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Shared;

use Illuminate\Support\Facades\Crypt;

/**
 * Pomocna klasa za citanje/pisanje `bytea` kolona koje cuvaju sifrovan licni/klinicki sadrzaj
 * (npr. `clinical_notes.content_enc`, `patient_identities.legal_name_enc`,
 * `patient_identities.contact_enc`, `patient_identities.date_of_birth_enc`). Modeli namjerno
 * NEMAJU cast za ova polja (vidi komentare u ClinicalNote.php i PatientIdentity.php) — sifrovanje
 * je posao domenskog sloja, ne modela.
 *
 * PDO pgsql vraca `bytea` kolone kao stream resurs, ne string — normalize() to rjesava prije
 * dalje obrade (potvrdjeno probnim upisom/citanjem nad `dh_b3` bazom).
 *
 * Sifrovanje ide kroz Laravel `Crypt` fasadu (APP_KEY, AES-256-CBC/GCM po config/app.php) —
 * namjerno bez novog composer paketa.
 */
final class EncryptedBinary
{
    public static function encrypt(?string $plaintext): ?string
    {
        return $plaintext === null ? null : Crypt::encryptString($plaintext);
    }

    public static function decrypt(mixed $stored): ?string
    {
        $raw = self::normalize($stored);

        return ($raw === null || $raw === '') ? null : Crypt::decryptString($raw);
    }

    /**
     * Pretvara sirovu vrijednost procitanu iz `bytea` kolone (string ili PDO stream resurs) u
     * plain PHP string, ili null ako kolona nema vrijednost.
     */
    public static function normalize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_resource($value)) {
            // Offset 0: PDO vraca bytea kao stream koji se cita od TRENUTNE pozicije. Isti model
            // procitan drugi put (npr. isti pacijent u dva termina u kalendaru, eager load dijeli
            // instancu) bez ovoga dobija prazan string i ime pacijenta "nestane" (spec 002).
            $contents = stream_get_contents($value, null, 0);

            return $contents === false ? '' : $contents;
        }

        // $value je namjerno mixed (sirova PDO vrijednost bytea kolone, string ili resource) —
        // resource slucaj je vec obradjen gore, preostalo je uvijek skalar iz baze.
        // @phpstan-ignore-next-line cast.string
        return (string) $value;
    }

    /**
     * Deterministicki HMAC hash (NE sifra) za polja koja treba porediti bez dekriptovanja —
     * npr. `national_id_hash` za deduplikaciju (T202, FR-003). Hex-enkodiran (ASCII) da se
     * izbjegnu binary-safety problemi kod pisanja u `bytea` kolonu preko PDO.
     */
    public static function deterministicHash(string $value): string
    {
        // config() vraca mixed po Laravel-ovom stubu; app.key je uvijek string (postavlja ga
        // APP_KEY env varijabla, bootstrap puca ranije ako nedostaje).
        // @phpstan-ignore-next-line cast.string
        return hash_hmac('sha256', mb_strtoupper(trim($value)), (string) config('app.key'));
    }
}
