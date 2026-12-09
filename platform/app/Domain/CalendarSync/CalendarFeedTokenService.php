<?php

declare(strict_types=1);

namespace App\Domain\CalendarSync;

use App\Models\CalendarFeedToken;
use App\Models\Provider;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Tajni, opozivi tokeni ICS feeda po pruzaocu (Google/Apple/Outlook "pretplata na URL").
 *
 * Token ima 40 slucajnih znakova (>= 190 bita), u bazi je samo SHA-256 hash, a sam token se vidi
 * JEDNOM pri izdavanju. Opoziv je trenutan (revoked_at), za razliku od starog potpisanog URL-a koji se
 * mogao ugasiti samo rotacijom APP_KEY. Feed je ogranicen na termine biznisa koji je izdao token.
 */
final class CalendarFeedTokenService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{0: CalendarFeedToken, 1: string} red i JEDNOKRATNO vidljiv token
     */
    public function issue(Provider $provider, string $label, ?string $userId = null): array
    {
        $organizationId = $this->tenant->id() ?? throw new InvalidArgumentException('Nema tenant konteksta.');
        $label = trim($label);

        if ($label === '' || mb_strlen($label) > 80) {
            throw new InvalidArgumentException('Naziv linka mora imati 1-80 znakova.');
        }

        $plain = Str::lower(Str::random(40));
        $token = CalendarFeedToken::create([
            'organization_id' => $organizationId,
            'provider_id' => $provider->id,
            'token_hash' => self::hash($plain),
            'label' => $label,
            'created_by_user_id' => $userId,
        ]);

        $this->record('calendar_feed.issued', $token, $userId);

        return [$token, $plain];
    }

    public function revoke(CalendarFeedToken $token, ?string $userId = null): void
    {
        if ($token->revoked_at !== null) {
            return;
        }

        $token->forceFill(['revoked_at' => now()])->save();
        $this->record('calendar_feed.revoked', $token, $userId);
    }

    public static function url(string $plainToken): string
    {
        return route('calendar.feed', ['token' => $plainToken]);
    }

    public static function hash(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    /**
     * Anonimno razrjesenje tokena: citanje reda ide kroz RLS politiku `token_lookup` (sesijski parametar
     * sa hashom), a vrijeme zadnjeg koristenja se belezi tek pod tenant kontekstom nadjenog reda.
     * Poziva se unutar DB transakcije; `$callback` dobija aktivan token i radi pod tenant kontekstom.
     *
     * @template T
     *
     * @param  callable(CalendarFeedToken): T  $callback
     * @return T|null null kad token ne postoji ili je opozvan
     */
    public function resolve(string $plainToken, callable $callback): mixed
    {
        if (preg_match('/^[a-z0-9]{40}$/', $plainToken) !== 1) {
            return null;
        }

        return DB::transaction(function () use ($plainToken, $callback): mixed {
            DB::statement('SELECT set_config(?, ?, true)', ['termini.calendar_feed_token_hash', self::hash($plainToken)]);
            $token = CalendarFeedToken::withoutTenantScope()->where('token_hash', self::hash($plainToken))->first();

            if (! $token instanceof CalendarFeedToken || ! $token->isActive()) {
                return null;
            }

            $this->variable->set($token->organization_id);

            return $this->tenant->runFor($token->organization_id, function () use ($token, $callback): mixed {
                CalendarFeedToken::query()->whereKey($token->id)->update(['last_used_at' => now()]);

                return $callback($token);
            });
        });
    }

    private function record(string $action, CalendarFeedToken $token, ?string $userId): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'calendar_feed_tokens',
            resourceId: $token->id,
            patientIdentityId: null,
            purpose: 'administration',
            consentGrantId: null,
            result: 'success',
            context: ['provider_id' => $token->provider_id],
            actorUserId: $userId,
            actingOrganizationId: $token->organization_id,
        ));
        $this->audit->flush();
    }
}
