<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Izdavanje i opoziv API tokena za pacijentskog mobilnog klijenta (ADR-0017).
 *
 * GRANICE IZ ADR-a, sve su ovdje sprovedene i ne smiju se olabaviti:
 *  1. token se izdaje TEK nakon pune prijave (lozinka + OTP kad je `mfa_required`) — ovaj servis
 *     se poziva iz PatientAuthController-a NAKON te provjere, nikad umjesto nje;
 *  2. token ima ROK (`config('sanctum.expiration')`, minute) — token bez isteka je trajan pristup
 *     klinickim podacima;
 *  3. token je vezan za UREDJAJ (`name`), da se izgubljen telefon moze opozvati pojedinacno bez
 *     odjave svih ostalih;
 *  4. izdavanje i opoziv IDU U AUDIT LOG — token je pristup klinickim podacima (Ustav §4).
 *
 * Sam plaintext token postoji SAMO u odgovoru na prijavu; u bazi je hash (Sanctum) i nikad se ne
 * loguje (AGENTS.md pravilo 7).
 */
final readonly class PatientApiTokenService
{
    /**
     * Sanctum `abilities` — namjerno JEDNA sposobnost umjesto '*': token mobilnog klijenta ne
     * smije moci sve sto i sesija osoblja. Sirenje ide dodavanjem imenovanih sposobnosti, ne
     * zvjezdicom.
     */
    public const string ABILITY_PATIENT = 'patient';

    /**
     * Sposobnost za API osoblja (ADR-0018). Odvojena od `patient` NAMJERNO: token pacijenta ne
     * smije nikad moci ono sto moze osoblje, ni obrnuto — a `abilities` je jedino mjesto gdje se
     * ta granica moze provjeriti prije nego zahtjev uopste dodje do policy sloja.
     */
    public const string ABILITY_STAFF = 'staff';

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  string  $deviceName  korisnicki prepoznatljiva oznaka uredjaja ("Amina — iPhone")
     */
    public function issue(User $user, string $deviceName, string $ability = self::ABILITY_PATIENT): NewAccessToken
    {
        $name = trim($deviceName);
        $token = $user->createToken(
            $name === '' ? 'mobile' : mb_substr($name, 0, 64),
            [$ability],
            $this->expiresAt(),
        );

        $this->audit('patient.api_token.issued', $user, $this->tokenId($token->accessToken->getKey()));

        return $token;
    }

    /**
     * Opoziv tokena kojim je zahtjev autentikovan (odjava na jednom uredjaju).
     */
    public function revokeCurrent(User $user): void
    {
        // Sanctumov stub tvrdi da `currentAccessToken()` uvijek vraca PersonalAccessToken, pa
        // PHPStan i `=== null` i `instanceof` oznaci kao uvijek-isto. U STVARNOSTI vraca null kad
        // je zahtjev autentikovan sesijom umjesto tokenom (`HasApiTokens::$accessToken` je tada
        // nepostavljen), a ovaj servis se zove i iz web konteksta. Provjera zato ostaje — bez nje
        // je odjava sesijskog korisnika fatalna greska umjesto no-opa.
        /** @phpstan-ignore-next-line instanceof.alwaysTrue */
        if (! ($token = $user->currentAccessToken()) instanceof PersonalAccessToken) {
            return;
        }

        $tokenId = $this->tokenId($token->getKey());
        $token->delete();

        $this->audit('patient.api_token.revoked', $user, $tokenId);
    }

    /**
     * Opoziv SVIH tokena (izgubljen uredjaj, promjena lozinke). Vraca broj opozvanih.
     */
    public function revokeAll(User $user): int
    {
        $count = $user->tokens()->count();
        $user->tokens()->delete();

        $this->audit('patient.api_token.revoked_all', $user, null);

        return $count;
    }

    /**
     * Audit zapis NIKAD ne nosi sam token — samo njegov ID (Ustav §4 trazi trag, pravilo 7
     * zabranjuje token u logu).
     *
     * ID ide u `context`, NE u `resource_id`: ta kolona je `uuid` (db/schema.sql sekcija 11), a
     * Sanctumov token ima `bigint` kljuc — upis bi pukao na "invalid input syntax for type uuid".
     */
    private function audit(string $action, User $user, ?string $tokenId): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'personal_access_token',
            resourceId: null,
            patientIdentityId: $user->patientIdentity?->id,
            purpose: null,
            consentGrantId: null,
            result: 'allowed',
            context: $tokenId === null ? [] : ['token_id' => $tokenId],
            actorUserId: $user->id,
        ));
    }

    /**
     * Null znaci "bez isteka" u Sanctumu — ovdje se NIKAD ne vraca null: nedostajuca ili
     * besmislena konfiguracija pada na 30 dana umjesto na trajan token (fail-closed).
     */
    /**
     * `getKey()` je `mixed` po Eloquent stubu; Sanctumov token ima bigint kljuc, pa je scalar.
     */
    private function tokenId(mixed $key): string
    {
        return is_scalar($key) ? (string) $key : '';
    }

    private function expiresAt(): CarbonImmutable
    {
        $minutes = config('sanctum.expiration');

        return CarbonImmutable::now()->addMinutes(is_numeric($minutes) && (int) $minutes > 0 ? (int) $minutes : 43200);
    }
}
