<?php

declare(strict_types=1);

namespace App\Domain\CalendarSync;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Notifications\NotificationConfig;
use App\Models\CalendarConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Google Calendar API v3 (events.insert/patch/delete/list). Kredencijali OAuth klijenta dolaze iz
 * config/calendar_sync.php (okruzenje), tokeni korisnika iz sifrovanih kolona veze; pristupni token
 * se osvjezava refresh tokenom kad istekne. Ne loguje tokene, tijela odgovora ni sadrzaj dogadjaja.
 *
 * Nije testiran protiv stvarnog Googlea (nema kredencijala u repou): ponasanje je pokriveno Http::fake
 * testovima ugovora (CalendarSyncTest), a prvi pravi poziv zahtijeva Google OAuth klijent i verifikaciju
 * aplikacije za osjetljivi scope.
 */
final class GoogleCalendarAdapter implements ExternalCalendar
{
    /** Oznaka naseg dogadjaja (extendedProperties.private) — da ga uvoz zauzeca ne vrati kao odsustvo. */
    public const string OURS_KEY = 'termini_appointment_id';

    public function createEvent(CalendarConnection $connection, ExternalEvent $event): string
    {
        $response = $this->request($connection)->post($this->events($connection), $this->body($event));
        $id = $response->json('id');

        if (! $response->successful() || ! is_string($id)) {
            throw new CalendarSyncException('Google: kreiranje dogadjaja nije uspjelo ('.$response->status().').');
        }

        return $id;
    }

    public function updateEvent(CalendarConnection $connection, string $externalEventId, ExternalEvent $event): void
    {
        $response = $this->request($connection)->patch($this->events($connection).'/'.rawurlencode($externalEventId), $this->body($event));

        if (! $response->successful()) {
            throw new CalendarSyncException('Google: izmjena dogadjaja nije uspjela ('.$response->status().').');
        }
    }

    public function deleteEvent(CalendarConnection $connection, string $externalEventId): void
    {
        $response = $this->request($connection)->delete($this->events($connection).'/'.rawurlencode($externalEventId));

        // 404/410: vec obrisan na Googleu — cilj je postignut.
        if (! $response->successful() && ! in_array($response->status(), [404, 410], true)) {
            throw new CalendarSyncException('Google: brisanje dogadjaja nije uspjelo ('.$response->status().').');
        }
    }

    public function listBusy(CalendarConnection $connection, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $blocks = [];
        $pageToken = null;

        do {
            $query = ['timeMin' => $from->utc()->toIso8601String(), 'timeMax' => $to->utc()->toIso8601String(), 'singleEvents' => 'true', 'showDeleted' => 'false', 'maxResults' => 250];

            if ($pageToken !== null) {
                $query['pageToken'] = $pageToken;
            }

            $response = $this->request($connection)->get($this->events($connection), $query);

            if (! $response->successful()) {
                throw new CalendarSyncException('Google: citanje dogadjaja nije uspjelo ('.$response->status().').');
            }

            $items = $response->json('items');

            foreach (is_array($items) ? $items : [] as $item) {
                $block = $this->block($item);

                if ($block instanceof ExternalBusyBlock) {
                    $blocks[] = $block;
                }
            }

            $next = $response->json('nextPageToken');
            $pageToken = is_string($next) ? $next : null;
        } while ($pageToken !== null);

        return $blocks;
    }

    private function block(mixed $item): ?ExternalBusyBlock
    {
        if (! is_array($item) || ! is_string($item['id'] ?? null)) {
            return null;
        }

        // Slobodni ("transparent") i otkazani dogadjaji ne zauzimaju vrijeme.
        if (($item['transparency'] ?? 'opaque') === 'transparent' || ($item['status'] ?? 'confirmed') === 'cancelled') {
            return null;
        }

        $start = is_array($item['start'] ?? null) ? ($item['start']['dateTime'] ?? $item['start']['date'] ?? null) : null;
        $end = is_array($item['end'] ?? null) ? ($item['end']['dateTime'] ?? $item['end']['date'] ?? null) : null;

        if (! is_string($start) || ! is_string($end)) {
            return null;
        }

        $private = is_array($item['extendedProperties'] ?? null) && is_array($item['extendedProperties']['private'] ?? null) ? $item['extendedProperties']['private'] : [];

        return new ExternalBusyBlock($item['id'], CarbonImmutable::parse($start), CarbonImmutable::parse($end), isset($private[self::OURS_KEY]));
    }

    /**
     * @return array<string, mixed>
     */
    private function body(ExternalEvent $event): array
    {
        return [
            'summary' => $event->title,
            'location' => $event->location,
            'start' => ['dateTime' => $event->start->utc()->toIso8601String()],
            'end' => ['dateTime' => $event->end->utc()->toIso8601String()],
            'extendedProperties' => ['private' => [self::OURS_KEY => $event->appointmentId]],
        ];
    }

    private function events(CalendarConnection $connection): string
    {
        return rtrim(NotificationConfig::string('calendar_sync.google.api_base', 'https://www.googleapis.com/calendar/v3'), '/').'/calendars/'.rawurlencode($connection->external_calendar_id).'/events';
    }

    private function request(CalendarConnection $connection): PendingRequest
    {
        return Http::withToken($this->accessToken($connection))
            ->acceptJson()
            ->timeout(NotificationConfig::int('calendar_sync.http_timeout', 15));
    }

    private function accessToken(CalendarConnection $connection): string
    {
        $token = EncryptedBinary::decrypt($connection->access_token_enc);

        if ($token !== null && $connection->token_expires_at !== null && $connection->token_expires_at->isFuture()) {
            return $token;
        }

        $refresh = EncryptedBinary::decrypt($connection->refresh_token_enc);

        if ($refresh === null) {
            throw new CalendarSyncException('Google: nema refresh tokena, potrebno je ponovo povezati kalendar.');
        }

        try {
            $response = $this->refresh($refresh);
        } catch (Throwable) {
            throw new CalendarSyncException('Google: osvjezavanje pristupa nije uspjelo.');
        }

        $access = $response->json('access_token');

        if (! $response->successful() || ! is_string($access)) {
            throw new CalendarSyncException('Google: osvjezavanje pristupa nije uspjelo ('.$response->status().').');
        }

        $expiresIn = $response->json('expires_in');
        $connection->forceFill([
            'access_token_enc' => EncryptedBinary::encrypt($access),
            'token_expires_at' => CarbonImmutable::now()->addSeconds(is_numeric($expiresIn) ? max(60, (int) $expiresIn - 60) : 3000),
        ])->save();

        return $access;
    }

    private function refresh(string $refreshToken): Response
    {
        return Http::asForm()->timeout(NotificationConfig::int('calendar_sync.http_timeout', 15))->post(NotificationConfig::string('calendar_sync.google.token_url'), [
            'client_id' => NotificationConfig::string('calendar_sync.google.client_id'),
            'client_secret' => NotificationConfig::string('calendar_sync.google.client_secret'),
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);
    }
}
