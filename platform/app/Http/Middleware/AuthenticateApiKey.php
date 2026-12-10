<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikacija API kljucem biznisa (port iz dental-saas PX-43): `Authorization: Bearer ntk.<org>.<id>.<tajna>`
 * (ili `X-Api-Key`). Parametar je potrebna dozvola: `api.key:appointments:read`.
 *
 * ORGANIZACIJA IZ KLJUCA: red je pod RLS-om, pa se RLS varijabla postavlja prije pretrage; organization_id
 * u kljucu nije tajna, a bez tacne tajne (hash_equals) ne otvara nista. Svaki neuspjeh je ISTI
 * 401 (nepostojeci, istekli, opozvani, pogresna tajna) — nema enumeracije. Pogresna dozvola je 403.
 * Rate limit je po kljucu (`rate_limit_per_minute`), uz IP limiter na ruti protiv pogadjanja.
 */
final class AuthenticateApiKey
{
    private const string UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $raw = $request->bearerToken() ?? $request->header('X-Api-Key');

        if (! is_string($raw) || preg_match('/^ntk\.('.self::UUID.')\.('.self::UUID.')\.([A-Za-z0-9]{48})$/', $raw, $m) !== 1) {
            return $this->unauthorized();
        }

        [, $organizationId, $keyId, $secret] = $m;
        $context = app(TenantContext::class);

        try {
            return DB::transaction(function () use ($context, $organizationId, $keyId, $secret, $scope, $request, $next): Response {
                app(SetsPostgresTenantVariable::class)->set($organizationId);
                $context->set($organizationId);

                $key = ApiKey::query()->where('organization_id', $organizationId)->find($keyId);

                if (! $key instanceof ApiKey || ! hash_equals($key->key_hash, hash('sha256', $secret)) || ! $key->isActive()) {
                    return $this->unauthorized();
                }

                if (! $key->hasScope($scope)) {
                    return response()->json(['message' => 'Forbidden'], 403);
                }

                $limiterKey = 'api-key:'.$key->id;

                if (RateLimiter::tooManyAttempts($limiterKey, $key->rate_limit_per_minute)) {
                    return response()->json(['message' => 'Too Many Requests'], 429, ['Retry-After' => (string) RateLimiter::availableIn($limiterKey)]);
                }

                RateLimiter::hit($limiterKey, 60);

                // Upis zadnje upotrebe najvise jednom u minuti (ne opterecuje svaki zahtjev).
                if ($key->last_used_at === null || $key->last_used_at->lessThan(CarbonImmutable::now()->subMinute())) {
                    $key->forceFill(['last_used_at' => CarbonImmutable::now()])->save();
                }

                /** @var Response $response */
                $response = $next($request);

                return $response;
            });
        } finally {
            $context->forget();
        }
    }

    private function unauthorized(): Response
    {
        return response()->json(['message' => 'Unauthenticated'], 401, ['WWW-Authenticate' => 'Bearer']);
    }
}
