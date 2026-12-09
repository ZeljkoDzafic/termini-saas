<?php

declare(strict_types=1);

namespace App\Domain\CalendarSync;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Notifications\NotificationConfig;
use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * OAuth 2.0 (authorization code, offline access) za Google Calendar. Klijentski kredencijali iz
 * okruzenja; `state` je sifrovan i vezan za korisnika, biznis i pruzaoca (CSRF zastita i nosi kontekst
 * kroz redirect). Tokeni se odmah cuvaju sifrovani; ne loguju se.
 */
final class GoogleOAuth
{
    private const int STATE_TTL_MINUTES = 10;

    public function authorizationUrl(string $organizationId, string $providerId, string $userId): string
    {
        $state = Crypt::encryptString((string) json_encode([
            'o' => $organizationId, 'p' => $providerId, 'u' => $userId, 'n' => Str::random(16), 'e' => CarbonImmutable::now()->addMinutes(self::STATE_TTL_MINUTES)->timestamp,
        ]));

        return NotificationConfig::string('calendar_sync.google.auth_url').'?'.http_build_query([
            'client_id' => NotificationConfig::string('calendar_sync.google.client_id'),
            'redirect_uri' => route('calendar.google.callback'),
            'response_type' => 'code',
            'scope' => NotificationConfig::string('calendar_sync.google.scope'),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /**
     * @return array{organization: string, provider: string, user: string}|null null kad je state neispravan ili istekao
     */
    public function parseState(string $state): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString($state), true);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($data) || ! is_string($data['o'] ?? null) || ! is_string($data['p'] ?? null) || ! is_string($data['u'] ?? null) || ! is_int($data['e'] ?? null) || $data['e'] < time()) {
            return null;
        }

        return ['organization' => $data['o'], 'provider' => $data['p'], 'user' => $data['u']];
    }

    /**
     * Razmjena koda za tokene i upis veze (tenant kontekst mora biti postavljen). Baca
     * CalendarSyncException ako Google odbije.
     */
    public function connect(string $organizationId, string $providerId, string $code): CalendarConnection
    {
        try {
            $response = Http::asForm()->timeout(NotificationConfig::int('calendar_sync.http_timeout', 15))->post(NotificationConfig::string('calendar_sync.google.token_url'), [
                'code' => $code,
                'client_id' => NotificationConfig::string('calendar_sync.google.client_id'),
                'client_secret' => NotificationConfig::string('calendar_sync.google.client_secret'),
                'redirect_uri' => route('calendar.google.callback'),
                'grant_type' => 'authorization_code',
            ]);
        } catch (Throwable) {
            throw new CalendarSyncException('Google: razmjena koda nije uspjela.');
        }

        $access = $response->json('access_token');
        $refresh = $response->json('refresh_token');

        if (! $response->successful() || ! is_string($access) || ! is_string($refresh)) {
            throw new CalendarSyncException('Google: razmjena koda nije uspjela ('.$response->status().').');
        }

        $expiresIn = $response->json('expires_in');

        return CalendarConnection::query()->updateOrCreate(
            ['organization_id' => $organizationId, 'provider_id' => $providerId, 'kind' => 'google'],
            [
                'access_token_enc' => EncryptedBinary::encrypt($access),
                'refresh_token_enc' => EncryptedBinary::encrypt($refresh),
                'token_expires_at' => CarbonImmutable::now()->addSeconds(is_numeric($expiresIn) ? max(60, (int) $expiresIn - 60) : 3000),
                'status' => 'active',
                'last_error' => null,
            ],
        );
    }
}
