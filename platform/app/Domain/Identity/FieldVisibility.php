<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * T109 / FR-015 — nivo vidljivosti pojedinačnog polja profesionalnog profila
 * (DENTIST-PROFILES.md "Privatnost i vidljivost"): public / visible_to_patients /
 * visible_to_practices / internal_platform_only. Vrijednosti su string ključevi kakvi se čuvaju
 * u `provider_profiles.field_visibility` jsonb mapi (polje => nivo).
 *
 * Sigurnosna pravila čitanja mape (forField):
 *   - polje BEZ eksplicitnog unosa je `public` — DENTIST-PROFILES.md kaže da stomatolog "može
 *     ograničiti neobavezna polja", tj. default je otvoren; OVO VAŽI SAMO za polja koja su već
 *     na bijeloj listi neobaveznih javnih polja (PublicProviderProfileSerializer) — polja van
 *     te liste se uopšte ne serijalizuju, pa default-otvoreno ne može otkriti interni podatak;
 *   - nepoznata/neispravna vrijednost nivoa pada na `internal_platform_only` (fail closed) —
 *     tipfeler u jsonb-u ne smije tiho objaviti polje.
 */
enum FieldVisibility: string
{
    case Public = 'public';
    case Patient = 'visible_to_patients';
    case Practice = 'visible_to_practices';
    case Internal = 'internal_platform_only';

    /**
     * Razrješava nivo vidljivosti jednog polja iz `field_visibility` jsonb mape.
     *
     * @param  array<string, mixed>  $fieldVisibility  sirova `provider_profiles.field_visibility` mapa
     */
    public static function forField(array $fieldVisibility, string $field): self
    {
        if (! array_key_exists($field, $fieldVisibility)) {
            // Bez eksplicitnog ograničenja polje ostaje javno (default otvoren, vidi klasni
            // komentar — bezbjedno samo uz whitelist polja u serializeru).
            return self::Public;
        }

        $raw = $fieldVisibility[$field];

        if (! is_string($raw)) {
            // Ne-string vrijednost (broj, objekat, null) — fail closed.
            return self::Internal;
        }

        // Nepoznat nivo (tipfeler, buduća vrijednost) — fail closed, nikad tiho javno.
        return self::tryFrom($raw) ?? self::Internal;
    }

    /**
     * Da li polje sa ovim nivoom smije u ANONIMNI javni odgovor — preživljava isključivo
     * `public`; pacijentski i ordinacijski nivoi zahtijevaju autentifikovan kontekst koji
     * javni direktorijum po definiciji nema.
     */
    public function visibleInPublicResponse(): bool
    {
        return $this === self::Public;
    }
}
