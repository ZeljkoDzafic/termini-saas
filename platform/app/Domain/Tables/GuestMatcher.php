<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Models\TableGuestKey;
use App\Models\TableSetting;

/**
 * Spajanje gostiju po telefonu ili e-mailu (spec 006 O02, ADR T-0007 D8 dopuna). ISKLJUCENO po zadanom (`table_settings.guest_matching_enabled`).
 *
 * Online kanal povezuje gosta sa ranijim posjetama samo uz njegov izricit pristanak (`GuestContact::linkHistory`); osoblje unosi gosta u vlastitu
 * evidenciju biznisa. Kontakt je sifrovan i nije pretraziv, pa se cuva samo slijepi indeks po biznisu (HMAC, bez citljivog podatka).
 * Identitet vezan za korisnicki nalog se NIKAD ne spaja ovim putem (gost bez prijave ne smije preuzeti tudju historiju vezanu za nalog).
 * Tenant kontekst obavezan (RLS).
 */
final class GuestMatcher
{
    /** Telefon se poredi po zadnjih 8 cifara (isti broj sa i bez pozivnog broja zemlje i vodece nule). */
    private const int PHONE_DIGITS = 8;

    public function enabled(TableSetting $settings): bool
    {
        return $settings->guest_matching_enabled;
    }

    public function permitted(TableSetting $settings, GuestContact $guest, bool $staff): bool
    {
        return $this->enabled($settings) && ($staff || $guest->linkHistory);
    }

    /**
     * Identitet istog gosta kod ovog biznisa ili null.
     */
    public function find(Location $location, GuestContact $guest): ?PatientIdentity
    {
        $hashes = $this->hashes($location, $guest);

        if ($hashes === []) {
            return null;
        }

        foreach ($hashes as $kind => $hash) {
            $key = TableGuestKey::query()->where('organization_id', $location->organization_id)->where('kind', $kind)->where('key_hash', $hash)->first();

            if (! $key instanceof TableGuestKey) {
                continue;
            }

            $identity = PatientIdentity::query()->whereKey($key->patient_identity_id)->first();

            if ($identity instanceof PatientIdentity && $identity->user_id === null) {
                return $identity;
            }
        }

        return null;
    }

    /**
     * Zapamti kontakt gosta za buduce rezervacije (idempotentno).
     */
    public function remember(Location $location, PatientIdentity $identity, GuestContact $guest, bool $staff): void
    {
        foreach ($this->hashes($location, $guest) as $kind => $hash) {
            TableGuestKey::query()->firstOrCreate(
                ['organization_id' => $location->organization_id, 'kind' => $kind, 'key_hash' => $hash],
                ['patient_identity_id' => $identity->id, 'consent_source' => $staff ? 'staff_entry' : 'guest_checkbox', 'consented_at' => now()],
            );
        }
    }

    /**
     * @return array<string, string> vrsta => HMAC (samo za popunjene i upotrebljive kontakte)
     */
    private function hashes(Location $location, GuestContact $guest): array
    {
        $out = [];
        $digits = preg_replace('/\D+/', '', $guest->phone) ?? '';

        if (strlen($digits) >= self::PHONE_DIGITS) {
            $out['phone'] = EncryptedBinary::deterministicHash($location->organization_id.'|phone|'.substr($digits, -self::PHONE_DIGITS));
        }

        $email = mb_strtolower(trim((string) $guest->email));

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            $out['email'] = EncryptedBinary::deterministicHash($location->organization_id.'|email|'.$email);
        }

        return $out;
    }
}
