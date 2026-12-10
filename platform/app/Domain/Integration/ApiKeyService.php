<?php

declare(strict_types=1);

namespace App\Domain\Integration;

use App\Models\ApiKey;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Izdavanje, rotacija i opoziv API kljuceva biznisa (port iz dental-saas PX-43). Radi u kontekstu biznisa
 * (TenantContext + RLS varijabla). Format kljuca: `ntk.<organization_id>.<key_id>.<tajna>`; tajna
 * se vraca JEDNOM i nikad ne ide u audit, log ni bazu (samo SHA-256 i prefiks od 8 znakova).
 */
final class ApiKeyService
{
    public const string SCOPE_LOCATIONS = 'locations:read';

    public const string SCOPE_APPOINTMENTS = 'appointments:read';

    /** @var list<string> */
    public const array SCOPES = [self::SCOPE_LOCATIONS, self::SCOPE_APPOINTMENTS];

    public const int MAX_LIFETIME_DAYS = 365;

    public const int DEFAULT_LIFETIME_DAYS = 90;

    public const int ROTATION_GRACE_HOURS = 24;

    public function __construct(private readonly TenantContext $tenant, private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $scopes
     * @return array{key: ApiKey, secret: string} `secret` je jedini put do punog kljuca
     */
    public function issue(string $name, array $scopes, ?User $actor, int $lifetimeDays = self::DEFAULT_LIFETIME_DAYS, int $rateLimitPerMinute = 60, ?string $rotatedFromId = null): array
    {
        $organizationId = $this->tenant->id();

        if ($organizationId === null) {
            throw new InvalidArgumentException('API kljuc se izdaje samo u kontekstu biznisa.');
        }

        $name = trim($name);
        $scopes = array_values(array_unique($scopes));

        if ($name === '' || $scopes === [] || array_diff($scopes, self::SCOPES) !== []) {
            throw new InvalidArgumentException('Naziv i barem jedna poznata dozvola su obavezni.');
        }

        $lifetimeDays = max(1, min(self::MAX_LIFETIME_DAYS, $lifetimeDays));
        $secret = Str::random(48);
        $id = (string) Str::uuid();

        $key = ApiKey::query()->create([
            'id' => $id,
            'organization_id' => $organizationId,
            'name' => mb_substr($name, 0, 80),
            'prefix' => substr($secret, 0, 8),
            'key_hash' => hash('sha256', $secret),
            'scopes' => $scopes,
            'rate_limit_per_minute' => max(1, min(600, $rateLimitPerMinute)),
            'expires_at' => CarbonImmutable::now()->addDays($lifetimeDays),
            'created_by_user_id' => $actor?->id,
            'rotated_from_id' => $rotatedFromId,
            'created_at' => CarbonImmutable::now(),
        ]);

        $this->record($rotatedFromId === null ? 'api_key.created' : 'api_key.rotated', $key, $actor);

        return ['key' => $key, 'secret' => sprintf('ntk.%s.%s.%s', $organizationId, $id, $secret)];
    }

    /**
     * Rotacija: novi kljuc istih dozvola; stari vazi jos kratko (grace) da klijent stigne da ga zamijeni.
     *
     * @return array{key: ApiKey, secret: string}
     */
    public function rotate(ApiKey $old, ?User $actor): array
    {
        $new = $this->issue($old->name, $old->scopes, $actor, self::DEFAULT_LIFETIME_DAYS, $old->rate_limit_per_minute, $old->id);

        $grace = CarbonImmutable::now()->addHours(self::ROTATION_GRACE_HOURS);

        if ($old->revoked_at === null && $old->expires_at->greaterThan($grace)) {
            $old->forceFill(['expires_at' => $grace])->save();
        }

        return $new;
    }

    public function revoke(ApiKey $key, ?User $actor): void
    {
        if ($key->revoked_at !== null) {
            return;
        }

        $key->forceFill(['revoked_at' => CarbonImmutable::now()])->save();
        $this->record('api_key.revoked', $key, $actor);
    }

    private function record(string $action, ApiKey $key, ?User $actor): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'api_keys',
            resourceId: $key->id,
            patientIdentityId: null,
            purpose: 'administration',
            consentGrantId: null,
            result: 'success',
            // Bez tajne i bez punog kljuca: samo prefiks, dozvole i rok.
            context: ['prefix' => $key->prefix, 'scopes' => $key->scopes, 'expires_at' => $key->expires_at->toIso8601String()],
            actorUserId: $actor?->id,
            actingOrganizationId: $key->organization_id,
        ));
        $this->audit->flush();
    }
}
