<?php

declare(strict_types=1);

namespace App\Domain\Notifications\OptIn;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Notifications\Marketing\MarketingConsentService;
use App\Enums\NotificationChannel;
use App\Models\PatientChannelIdentity;
use App\Models\PracticeRelationship;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;
use Illuminate\Support\Facades\Log;

/**
 * Dolazna WhatsApp poruka "STOP" (X41) kao odjava: povlaci opt-in WhatsApp kanala za broj sa kojeg je poruka stigla i
 * opoziva SVE marketinske pristanke tog klijenta kod svih biznisa sa kojima ima odnos (opoziv je po biznisu, u njegovom
 * kontekstu). Broj se uparuje samo sa `patient_channel_identities` (OTT kanal postoji iskljucivo uz opt-in identitet);
 * nepoznat broj se ignorise. Broj i tekst poruke se NIKAD ne loguju (AGENTS.md pravilo 7).
 */
final class WhatsAppStopHandler
{
    /** Rijeci koje se tretiraju kao odjava (poredjenje bez razlike u velicini slova, nakon trim-a). */
    private const array STOP_WORDS = ['stop', 'odjava', 'odjavi', 'odjavite', 'otkazi pretplatu', 'unsubscribe', 'prekini', 'стоп', 'одјава'];

    public function __construct(
        private readonly ChannelOptInService $optIn,
        private readonly MarketingConsentService $consents,
    ) {}

    public static function isStopMessage(string $text): bool
    {
        $normalized = mb_strtolower(trim($text, " \t\n\r\0\x0B.!"));

        return in_array($normalized, self::STOP_WORDS, true);
    }

    /**
     * Opt-in (T304): token iz linka potvrdjuje da je klijent svjesno poceo razgovor; upisuje se broj (wa_id) sa opt-inom.
     *
     * @return bool true ako je token vazeci za WhatsApp i opt-in je upisan
     */
    public function optIn(string $from, string $token): bool
    {
        $digits = preg_replace('/\D+/', '', $from) ?? '';
        $redeemed = $digits !== '' ? $this->optIn->redeem($token) : null;

        if ($redeemed === null || ! $redeemed->allowsChannel(NotificationChannel::Whatsapp)) {
            return false;
        }

        $this->optIn->recordOptIn($redeemed->patient_identity_id, NotificationChannel::Whatsapp, $digits);

        return true;
    }

    /**
     * @return bool true ako je broj poznat i odjava je provedena
     */
    public function handle(string $from): bool
    {
        $digits = preg_replace('/\D+/', '', $from) ?? '';

        if (strlen($digits) < 8) {
            return false;
        }

        $variants = [$digits, '+'.$digits];
        $hashes = array_map(static fn (string $v): string => EncryptedBinary::deterministicHash($v), $variants);

        $identities = PatientChannelIdentity::query()
            ->where('channel', NotificationChannel::Whatsapp->value)
            ->whereIn('identifier_hash', $hashes)
            ->get();

        if ($identities->isEmpty()) {
            Log::info('notifications.whatsapp_stop', ['outcome' => 'unknown_number']);

            return false;
        }

        foreach ($variants as $variant) {
            $this->optIn->revokeOptInByIdentifier(NotificationChannel::Whatsapp, $variant);
        }

        foreach ($identities as $identity) {
            $patientId = $identity->patient_identity_id;
            // Webhook nema sesiju: odnosi klijenta se citaju kroz `patient_own_read` (termini.patient_identity_id), pa se opoziv radi po biznisu u njegovom kontekstu.
            $organizationIds = CrossTenantAccess::forPatient($patientId, static fn () => PracticeRelationship::withoutTenantScope()
                ->where('patient_identity_id', $patientId)
                ->pluck('organization_id'))
                ->unique()
                ->filter(static fn (mixed $id): bool => is_string($id));

            foreach ($organizationIds as $organizationId) {
                RunsInTenant::run($organizationId, fn (): int => $this->consents->revokeAll($patientId, 'whatsapp_stop'));
            }
        }

        Log::info('notifications.whatsapp_stop', ['outcome' => 'revoked']);

        return true;
    }
}
