<?php

namespace Tests\Feature\MailRotation;

use App\Support\MailRotation\Cast;
use App\Support\MailRotation\MessagePriority;
use App\Support\MailRotation\ProviderConfig;
use App\Support\MailRotation\ProviderTransportFactory;
use App\Support\MailRotation\StatsReader;
use App\Support\MailRotation\StatsRecorder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/** Durable aggregates (needs the database; the rotation core tests do not). */
class MailRotationStatsTest extends TestCase
{
    use DatabaseTransactions; // this repo's TestCase does not wrap tests in a transaction
    use RestrictedDatabaseRole;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-03-10 12:30:00', 'UTC'));
        config(['mail_rotation.stats.enabled' => true, 'mail_rotation.timezone' => 'UTC']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function outcomes_are_aggregated_per_hour_provider_class_and_outcome(): void
    {
        $r = app(StatsRecorder::class);
        $r->record('brevo', 'sent', MessagePriority::Critical, 100);
        $r->record('brevo', 'sent', MessagePriority::Critical, 300);
        $r->record('brevo', 'failed_transient', MessagePriority::Normal, 50);
        $r->record('-', 'all_unavailable', MessagePriority::Normal, 0);

        $this->assertSame(2, DB::table('mail_rotation_stats')->count());
        $sent = DB::table('mail_rotation_stats')->where('outcome', 'sent')->first();
        $this->assertNotNull($sent);
        $this->assertEquals(2, $sent->count);
        $this->assertEquals(400, $sent->duration_ms_total);
        $this->assertSame(['id', 'provider', 'bucket_hour', 'priority', 'outcome', 'count', 'duration_ms_total', 'created_at', 'updated_at'], array_keys((array) $sent), 'no recipient or content column');
    }

    #[Test]
    public function history_reads_the_aggregates_back(): void
    {
        $r = app(StatsRecorder::class);
        $r->record('brevo', 'sent', MessagePriority::Normal, 10);
        Carbon::setTestNow(Carbon::parse('2026-03-09 08:00:00', 'UTC'));
        $r->record('resend', 'sent', MessagePriority::Critical, 10);
        $r->record('resend', 'failed_auth', MessagePriority::Critical, 10);
        $r->record('resend', 'failed_rejected', MessagePriority::Normal, 10);
        Carbon::setTestNow(Carbon::parse('2026-03-10 12:30:00', 'UTC'));

        $h = app(StatsReader::class)->history(30);

        $this->assertCount(30, $h['days']);
        $this->assertSame(['brevo', 'resend'], $h['providers']);
        $this->assertSame(['sent' => 2, 'failed' => 1, 'rejected' => 1], $h['totals']);
        $today = $h['days'][29];
        $this->assertSame('2026-03-10', $today['date']);
        $this->assertSame(1, $today['providers']['brevo']['sent']);
        $this->assertSame(['sent' => 1, 'failed' => 1], $h['by_priority']['critical']);
        $this->assertSame(['brevo' => ['hour' => 1, 'day' => 1, 'month' => 1], 'resend' => ['hour' => 0, 'day' => 0, 'month' => 1]], app(StatsReader::class)->sentNow());
    }

    #[Test]
    public function the_rotator_records_every_send_and_failover_attempt(): void
    {
        config(['mail_rotation.cache_store' => 'array', 'mail_rotation.providers' => [
            'a' => ['enabled' => true, 'host' => 'a', 'port' => 587, 'username' => 'u', 'password' => 'p', 'from_address' => 'x@a.example.test', 'priority' => 1],
            'b' => ['enabled' => true, 'host' => 'b', 'port' => 587, 'username' => 'u', 'password' => 'p', 'from_address' => 'x@b.example.test', 'priority' => 2],
        ]]);
        $this->app->instance(ProviderTransportFactory::class, new class extends ProviderTransportFactory
        {
            public function make(ProviderConfig $p): TransportInterface
            {
                return new class($p->host) implements TransportInterface
                {
                    public function __construct(private string $n) {}

                    public function send(RawMessage $m, ?Envelope $e = null): SentMessage
                    {
                        if ($this->n === 'a') {
                            throw new TransportException('Connection timed out');
                        }

                        return new SentMessage($m, $e ?? Envelope::create($m));
                    }

                    public function __toString(): string
                    {
                        return 'fake';
                    }
                };
            }
        });

        Mail::mailer('rotating')->raw('x', fn (Message $m) => $m->to('someone@recipient.example.test')->subject('s'));

        $this->assertSame(['failed_transient' => 1, 'sent' => 1], DB::table('mail_rotation_stats')->pluck('count', 'outcome')->map(fn (mixed $c): int => Cast::int($c))->sortKeys()->all());
        $this->assertSame(0, DB::table('mail_rotation_stats')->where('provider', 'like', '%recipient%')->count());
    }

    #[Test]
    public function a_stats_failure_never_breaks_sending(): void
    {
        DB::statement('DROP TABLE mail_rotation_stats');
        app(StatsRecorder::class)->record('brevo', 'sent', MessagePriority::Normal, 1);
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function old_aggregates_can_be_pruned(): void
    {
        $r = app(StatsRecorder::class);
        Carbon::setTestNow(Carbon::parse('2025-01-01 00:00:00', 'UTC'));
        $r->record('brevo', 'sent', MessagePriority::Normal, 1);
        Carbon::setTestNow(Carbon::parse('2026-03-10 12:30:00', 'UTC'));
        $r->record('brevo', 'sent', MessagePriority::Normal, 1);

        $this->assertSame(1, $r->prune(400));
        $this->assertSame(1, DB::table('mail_rotation_stats')->count());
    }

    #[Test]
    public function stats_table_is_global_without_tenant_data_or_row_level_security(): void
    {
        // Aggregates only (provider/hour/class/outcome): no organization_id, so no RLS policy. The table is
        // owned by the application role (it runs the migrations), hence FORCE RLS elsewhere does not affect it.
        $columns = DB::table('information_schema.columns')->where('table_name', 'mail_rotation_stats')->pluck('column_name')->all();
        $this->assertNotContains('organization_id', $columns);

        /** @var object{relrowsecurity: bool, relforcerowsecurity: bool} $flags */
        $flags = DB::selectOne('SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE relname = ?', ['mail_rotation_stats']);
        $this->assertFalse((bool) $flags->relrowsecurity);
        $this->assertFalse((bool) $flags->relforcerowsecurity);

        app(StatsRecorder::class)->record('brevo', 'sent', MessagePriority::Normal, 1);
        $this->assertSame(1, DB::table('mail_rotation_stats')->count(), 'application role can write without a tenant context');
    }

    public function test_application_role_without_bypass_can_write_stats_under_force_rls(): void
    {
        $this->prepareRestrictedRole();
        $this->asRestricted();

        app(StatsRecorder::class)->record('brevo', 'sent', MessagePriority::Normal, 1);

        $this->asOwner();
        $this->assertSame(1, DB::table('mail_rotation_stats')->count(), 'a NOSUPERUSER NOBYPASSRLS role writes the global stats table without any tenant context');
    }
}
