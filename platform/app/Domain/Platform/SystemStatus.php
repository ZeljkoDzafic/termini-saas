<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Billing\Plans\Plan;
use App\Domain\Billing\Plans\PlanCatalog;
use App\Support\Tenancy\CrossTenantAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * Pregled stanja platforme za platformskog administratora: zdravlje servisa, kanali poruka,
 * isporuka obavjestenja, rast (ordinacije, korisnici, pretplate).
 *
 * NAMJERNO samo brojevi i tehnicki podaci. Nijedan red ne nosi pacijenta (ni ime ni kontakt ni
 * patient_identity_id), a tekst greske provajdera se maskira jer provajderi znaju u poruku
 * ubaciti broj telefona primaoca (AGENTS.md pravilo 7).
 *
 * Tabele koje se citaju (organizations, users, subscriptions, notification_log, pending_signups,
 * failed_jobs) nemaju RLS; platformski panel nema tenant kontekst i ne smije ga glumiti.
 */
final class SystemStatus
{
    public const HEARTBEAT_KEY = 'platform.scheduler.heartbeat';

    public const CHANNELS = ['telegram', 'viber', 'whatsapp', 'sms', 'email'];

    /**
     * @return list<array{key: string, ok: bool, detail: string}>
     */
    public function health(): array
    {
        $checks = [];

        try {
            DB::select('select 1');
            $checks[] = ['key' => 'database', 'ok' => true, 'detail' => 'PostgreSQL'];
        } catch (\Throwable) {
            $checks[] = ['key' => 'database', 'ok' => false, 'detail' => '-'];
        }

        try {
            $probe = 'platform.health.'.bin2hex(random_bytes(4));
            Cache::put($probe, '1', 10);
            $ok = Cache::get($probe) === '1';
            Cache::forget($probe);
            $checks[] = ['key' => 'cache', 'ok' => $ok, 'detail' => self::str(config('cache.default'))];
        } catch (\Throwable) {
            $checks[] = ['key' => 'cache', 'ok' => false, 'detail' => self::str(config('cache.default'))];
        }

        try {
            $size = Queue::size();
            $checks[] = ['key' => 'queue', 'ok' => $size < 1000, 'detail' => (string) $size];
        } catch (\Throwable) {
            $checks[] = ['key' => 'queue', 'ok' => false, 'detail' => self::str(config('queue.default'))];
        }

        $failed = $this->failedJobsLastDay();
        $checks[] = ['key' => 'failed_jobs', 'ok' => $failed === 0, 'detail' => (string) $failed];

        $beat = Cache::get(self::HEARTBEAT_KEY);
        $age = is_string($beat) ? now()->diffInMinutes(CarbonImmutable::parse($beat), true) : null;
        $checks[] = ['key' => 'scheduler', 'ok' => $age !== null && $age <= 5, 'detail' => $age === null ? '-' : (string) (int) $age];

        return $checks;
    }

    /**
     * Konfigurisan = postoje kredencijali; ukljucen = *_ENABLED. Vrijednosti se nikad ne vracaju.
     *
     * @return list<array{channel: string, enabled: bool, configured: bool}>
     */
    public function channels(): array
    {
        $required = [
            'telegram' => ['bot_token', 'webhook_secret', 'bot_username'],
            'viber' => ['auth_token', 'sender_name'],
            'whatsapp' => ['access_token', 'phone_number_id'],
            'sms' => ['api_key', 'base_url'],
        ];

        $rows = [];

        foreach ($required as $channel => $keys) {
            $configured = true;

            foreach ($keys as $key) {
                $configured = $configured && trim(self::str(config("notifications.channels.{$channel}.{$key}"))) !== '';
            }

            $rows[] = [
                'channel' => $channel,
                'enabled' => (bool) config("notifications.channels.{$channel}.enabled"),
                'configured' => $configured,
            ];
        }

        $mailer = self::str(config('mail.default'));
        $rows[] = ['channel' => 'email', 'enabled' => ! in_array($mailer, ['log', 'array'], true), 'configured' => trim(self::str(config('mail.from.address'))) !== ''];

        return $rows;
    }

    /**
     * Broj obavjestenja po kanalu i statusu u zadnjih N sati.
     *
     * @return array<string, array{sent: int, delivered: int, failed: int, queued: int, total: int}>
     */
    public function deliveries(int $hours): array
    {
        // `notification_log` je pod RLS-om: pregled preko svih biznisa je platformski.
        $rows = CrossTenantAccess::asPlatformAdmin(static fn () => DB::table('notification_log')
            ->where('created_at', '>=', now()->subHours($hours))
            ->selectRaw("channel,
                count(*) filter (where delivered_at is not null) as delivered,
                count(*) filter (where status = 'sent' and delivered_at is null) as sent,
                count(*) filter (where status = 'failed') as failed,
                count(*) filter (where status not in ('sent', 'failed') and delivered_at is null) as queued,
                count(*) as total")
            ->groupBy('channel')
            ->get());

        $out = [];

        foreach (self::CHANNELS as $channel) {
            $out[$channel] = ['sent' => 0, 'delivered' => 0, 'failed' => 0, 'queued' => 0, 'total' => 0];
        }

        foreach ($rows as $row) {
            $out[self::str($row->channel)] = [
                'sent' => self::int($row->sent),
                'delivered' => self::int($row->delivered),
                'failed' => self::int($row->failed),
                'queued' => self::int($row->queued),
                'total' => self::int($row->total),
            ];
        }

        return $out;
    }

    /**
     * Zadnje neuspjele poruke, bez ikakvog podatka o pacijentu.
     *
     * @return list<array{at: string, organization: string, channel: string, template: string, error: string}>
     */
    public function recentFailures(int $limit = 15): array
    {
        $rows = CrossTenantAccess::asPlatformAdmin(static fn () => DB::table('notification_log as n')
            ->join('organizations as o', 'o.id', '=', 'n.organization_id')
            ->where('n.status', 'failed')
            ->orderByDesc('n.created_at')
            ->limit($limit)
            ->get(['n.created_at', 'o.public_name', 'o.legal_name', 'n.channel', 'n.template_key', 'n.error']))
            ->map(fn (object $r): array => [
                'at' => self::str($r->created_at),
                'organization' => self::str($r->public_name ?: $r->legal_name),
                'channel' => self::str($r->channel),
                'template' => self::str($r->template_key),
                'error' => self::maskError(is_string($r->error) ? $r->error : ''),
            ])
            ->values()
            ->all();

        return array_values($rows);
    }

    /**
     * @return array{organizations: array<string, int>, signups_open: int, users_total: int, users_new_7d: int, patients_with_login: int, subscriptions: array<string, array<string, int>>, mrr_bam: int}
     */
    public function growth(): array
    {
        $orgs = [];

        foreach (DB::table('organizations')->selectRaw('status, count(*) as c')->groupBy('status')->get() as $row) {
            $orgs[self::str($row->status)] = self::int($row->c);
        }

        $subs = [];
        $mrr = 0;
        $catalog = app(PlanCatalog::class);

        // `subscriptions` je pod RLS-om: zbirni pregled za platform panel cita se kao platforma.
        foreach (CrossTenantAccess::asPlatformAdmin(static fn () => DB::table('subscriptions')->selectRaw('plan_code, status, count(*) as c')->groupBy('plan_code', 'status')->get()) as $row) {
            $plan = self::str($row->plan_code);
            $subs[$plan][self::str($row->status)] = self::int($row->c);

            if ($row->status === 'active') {
                $found = $catalog->find($plan);
                $price = $found instanceof Plan ? ($catalog->monthlyPrice($found, 'BAM') ?? 0) : 0;
                $mrr += $price * self::int($row->c);
            }
        }

        return [
            'organizations' => $orgs,
            'signups_open' => DB::table('pending_signups')->whereNull('consumed_at')->where('expires_at', '>', now())->count(),
            'users_total' => DB::table('users')->count(),
            'users_new_7d' => DB::table('users')->where('created_at', '>=', now()->subDays(7))->count(),
            'patients_with_login' => DB::table('patient_identities')->whereNotNull('user_id')->count(),
            'subscriptions' => $subs,
            'mrr_bam' => $mrr,
        ];
    }

    public function failedJobsLastDay(): int
    {
        return DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
    }

    /**
     * Brojevi od 6+ cifara (telefoni, chat_id) i email adrese iz teksta greske provajdera.
     */
    public static function maskError(string $error): string
    {
        $masked = (string) preg_replace('/\+?\d[\d\s-]{5,}\d/', '•••', $error);
        $masked = (string) preg_replace('/[^\s@]+@[^\s@]+\.[^\s@]+/', '•••@•••', $masked);

        return mb_strimwidth($masked, 0, 180, '…');
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
