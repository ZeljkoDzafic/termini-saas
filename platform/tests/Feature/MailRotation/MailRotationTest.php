<?php

namespace Tests\Feature\MailRotation;

use App\Support\MailRotation\CircuitBreaker;
use App\Support\MailRotation\Concerns\ReleaseWhenMailUnavailable;
use App\Support\MailRotation\Concerns\RetriesWhenMailUnavailable;
use App\Support\MailRotation\Denial;
use App\Support\MailRotation\DnsChecker;
use App\Support\MailRotation\Exceptions\AllProvidersUnavailableException;
use App\Support\MailRotation\Exceptions\DeliveryRejectedException;
use App\Support\MailRotation\MessagePriority;
use App\Support\MailRotation\ProviderConfig;
use App\Support\MailRotation\ProviderRegistry;
use App\Support\MailRotation\QuotaStore;
use App\Support\MailRotation\Reservation;
use App\Support\MailRotation\RotationStatus;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;

class MailRotationTest extends MailRotationTestCase
{
    private function quota(): QuotaStore
    {
        return app(QuotaStore::class);
    }

    private function provider(string $name): ProviderConfig
    {
        $provider = app(ProviderRegistry::class)->find($name);
        $this->assertNotNull($provider);

        return $provider;
    }

    #[Test]
    public function first_available_by_priority_is_used(): void
    {
        $this->useProviders(['a' => ['priority' => 5], 'b' => ['priority' => 1]]);
        $this->mail();
        $this->mail();

        $this->assertSame(['b', 'b'], $this->sentBy());
    }

    #[Test]
    public function weighted_strategy_round_robins_by_weight(): void
    {
        config(['mail_rotation.strategy' => 'weighted']);
        $this->useProviders(['a' => ['priority' => 1, 'weight' => 2], 'b' => ['priority' => 2, 'weight' => 1]]);
        for ($i = 0; $i < 6; $i++) {
            $this->mail();
        }

        $counts = array_count_values($this->sentBy());
        $this->assertSame(4, $counts['a']);
        $this->assertSame(2, $counts['b']);
    }

    #[Test]
    public function fails_over_to_next_provider_and_gives_the_quota_back(): void
    {
        $this->failWith('a', 1, 'Connection could not be established');
        $this->mail();

        $this->assertSame(['b'], $this->sentBy());
        $this->assertSame(0, $this->quota()->used($this->provider('a'), 'day'), 'failed attempt must not consume quota');
        $this->assertSame(1, $this->quota()->used($this->provider('b'), 'day'));
    }

    #[Test]
    public function circuit_opens_after_threshold_and_recloses(): void
    {
        $this->failWith('a', 3);
        $this->mail();
        $this->mail(); // 2nd failure of a opens the circuit
        $this->assertSame(2, $this->attempts['a']);

        $this->mail();
        $this->assertSame(2, $this->attempts['a'], 'open circuit: a is not tried');
        $this->assertSame('open', app(CircuitBreaker::class)->snapshot('a')['state']);

        Carbon::setTestNow(Carbon::now()->addSeconds(301));
        $this->mail(); // half open: third scripted failure re-opens at once
        $this->assertSame(3, $this->attempts['a']);
        $this->assertSame('open', app(CircuitBreaker::class)->snapshot('a')['state']);

        Carbon::setTestNow(Carbon::now()->addSeconds(301));
        $this->mail(); // success closes
        $this->assertSame('closed', app(CircuitBreaker::class)->snapshot('a')['state']);
        $this->assertSame('a', $this->sentBy()[count($this->sent) - 1]);
    }

    #[Test]
    public function authentication_error_opens_the_circuit_immediately(): void
    {
        $this->failWith('a', 1, 'Failed to authenticate on SMTP server (code 535)', 535);
        $this->mail();
        $this->mail();

        $this->assertSame(1, $this->attempts['a']);
        $this->assertSame('open', app(CircuitBreaker::class)->snapshot('a')['state']);
        $this->assertSame(['b', 'b'], $this->sentBy());
    }

    #[Test]
    public function permanent_recipient_rejection_does_not_trip_breaker_or_loop(): void
    {
        $this->failWith('a', 1, 'Unable to send an email: mailbox unavailable (code 550).', 550);
        $this->failWith('b', 1, 'Unable to send an email: mailbox unavailable (code 550).', 550);

        $this->expectException(DeliveryRejectedException::class);
        try {
            $this->mail();
        } finally {
            $this->assertSame('closed', app(CircuitBreaker::class)->snapshot('a')['state']);
            $this->assertSame(0, app(CircuitBreaker::class)->failures('a'));
        }
    }

    #[Test]
    public function daily_hourly_and_monthly_quotas_reset_on_their_boundaries(): void
    {
        $this->useProviders(['a' => ['limits' => ['hour' => 2, 'day' => 3, 'month' => 4]]]);
        $this->mail();
        $this->mail();
        try {
            $this->mail();
            $this->fail('hour limit of 2 must block the 3rd');
        } catch (AllProvidersUnavailableException $e) {
            $this->assertSame(30 * 60, $e->retryAfterSeconds, 'resets at the top of the hour (12:30 -> 13:00)');
        }

        Carbon::setTestNow(Carbon::parse('2026-03-10 13:00:01', 'UTC')); // new hour, same day
        $this->mail(); // 3rd of the day
        $this->assertSame(3, $this->quota()->used($this->provider('a'), 'day'));
        $this->assertSame(1, $this->quota()->used($this->provider('a'), 'hour'));
        $this->expectException(AllProvidersUnavailableException::class);
        $this->mail(); // day limit 3 reached
    }

    #[Test]
    public function day_and_month_reset(): void
    {
        $this->useProviders(['a' => ['limits' => ['day' => 1, 'month' => 2]]]);
        $this->mail();
        Carbon::setTestNow(Carbon::parse('2026-03-11 00:00:05', 'UTC'));
        $this->mail(); // new day, month now 2/2
        Carbon::setTestNow(Carbon::parse('2026-03-12 09:00:00', 'UTC'));
        try {
            $this->mail();
            $this->fail('month limit must block');
        } catch (AllProvidersUnavailableException $e) {
            $this->assertSame(Carbon::now()->diffInSeconds(Carbon::parse('2026-04-01 00:00:00', 'UTC'), true), (float) $e->retryAfterSeconds);
        }
        Carbon::setTestNow(Carbon::parse('2026-04-01 00:00:01', 'UTC'));
        $this->mail();
        $this->assertCount(3, $this->sent);
    }

    #[Test]
    public function configured_timezone_defines_the_day_boundary(): void
    {
        config(['mail_rotation.timezone' => 'Europe/Sarajevo']);
        $this->useProviders(['a' => ['limits' => ['day' => 1]]]);
        Carbon::setTestNow(Carbon::parse('2026-03-10 22:30:00', 'UTC')); // 23:30 in Sarajevo (UTC+1)
        $this->mail();
        Carbon::setTestNow(Carbon::parse('2026-03-10 23:10:00', 'UTC')); // 00:10 next day in Sarajevo, same UTC day
        $this->mail();
        $this->assertCount(2, $this->sent);
    }

    #[Test]
    public function safety_margin_lowers_the_effective_limit(): void
    {
        config(['mail_rotation.safety_margin' => 0.9]);
        $this->useProviders(['a' => ['limits' => ['day' => 10]]]);
        $this->assertSame(9, $this->quota()->effectiveLimit($this->provider('a'), 'day'));
        for ($i = 0; $i < 9; $i++) {
            $this->mail();
        }
        $this->expectException(AllProvidersUnavailableException::class);
        $this->mail();
    }

    #[Test]
    public function critical_mail_uses_the_reserved_share_normal_mail_cannot(): void
    {
        $this->useProviders(['a' => ['limits' => ['day' => 10]]]); // reserve 20% => normal 8, critical 10
        config(['mail_rotation.reserved.critical' => 0.2]);
        for ($i = 0; $i < 8; $i++) {
            $this->mail('normal');
        }
        try {
            $this->mail('normal');
            $this->fail('normal mail must not touch the critical reserve');
        } catch (AllProvidersUnavailableException) {
        }
        $this->mail('critical');
        $this->mail('critical');
        $this->assertCount(10, $this->sent);
        $this->expectException(AllProvidersUnavailableException::class);
        $this->mail('critical');
    }

    #[Test]
    public function bulk_is_refused_by_default_and_limited_to_a_spare_share_when_enabled(): void
    {
        try {
            $this->mail('bulk');
            $this->fail('bulk is off by default');
        } catch (DeliveryRejectedException) {
        }
        $this->assertSame([], $this->sent);

        config(['mail_rotation.bulk.enabled' => true, 'mail_rotation.bulk.max_usage' => 0.5]);
        $this->useProviders(['a' => ['limits' => ['day' => 10]]]);
        for ($i = 0; $i < 5; $i++) {
            $this->mail('bulk');
        }
        $this->expectException(AllProvidersUnavailableException::class);
        $this->mail('bulk');
    }

    #[Test]
    public function when_everything_is_exhausted_the_message_is_not_lost_and_retry_after_points_at_the_first_reset(): void
    {
        $this->useProviders(['a' => ['limits' => ['hour' => 1]], 'b' => ['limits' => ['day' => 1]]]);
        $this->mail();
        $this->mail();

        try {
            $this->mail();
            $this->fail('expected exhaustion');
        } catch (AllProvidersUnavailableException $e) {
            $this->assertSame(30 * 60, $e->retryAfterSeconds, 'a resets first (next hour)');
            $this->assertSame(['a' => 'quota_hour', 'b' => 'quota_day'], $e->reasons);
            $this->assertStringNotContainsString('recipient', $e->getMessage());
        }
        $this->assertCount(2, $this->sent);

        // The queue sees the exception and retries; mailables can opt in to long backoff.
        $mailable = new class
        {
            use RetriesWhenMailUnavailable;
        };
        $this->assertGreaterThan(5, $mailable->tries);
        $this->assertSame(60, $mailable->backoff()[0]);

        $released = null;
        $job = new class($e)
        {
            public ?int $releasedFor = null;

            public function __construct(public mixed $e) {}

            public function release(int $delay): void
            {
                $this->releasedFor = $delay;
            }
        };
        (new ReleaseWhenMailUnavailable)->handle($job, fn () => throw new AllProvidersUnavailableException(1800, ['a' => 'quota_hour']));
        $this->assertSame(1800, $job->releasedFor);
    }

    #[Test]
    public function no_eligible_provider_also_throws_instead_of_dropping(): void
    {
        $this->useProviders(['a' => ['enabled' => false]]);
        $this->expectException(AllProvidersUnavailableException::class);
        $this->mail();
    }

    #[Test]
    public function parallel_workers_cannot_overshoot_the_limit(): void
    {
        $this->useProviders(['a' => ['limits' => ['day' => 5]]]);
        $p = $this->provider('a');
        $workerA = new QuotaStore(app('cache'));
        $workerB = new QuotaStore(app('cache'));

        $granted = 0;
        for ($i = 0; $i < 20; $i++) {
            $r = ($i % 2 ? $workerA : $workerB)->reserve($p, MessagePriority::Critical);
            $granted += $r instanceof Reservation ? 1 : 0;
        }
        $this->assertSame(5, $granted);
        $this->assertSame(5, $workerA->used($p, 'day'));
    }

    #[Test]
    public function a_worker_holding_the_provider_lock_makes_others_back_off_instead_of_overshooting(): void
    {
        $this->useProviders(['a' => ['limits' => ['day' => 5]]]);
        $lock = Cache::lock('mailrot:a:lock', 10);
        $this->assertTrue($lock->get());

        $r = $this->quota()->reserve($this->provider('a'), MessagePriority::Critical);
        $this->assertInstanceOf(Denial::class, $r);
        $this->assertSame('lock_busy', $r->reason);
        $this->assertSame(0, $this->quota()->used($this->provider('a'), 'day'));

        $lock->release();
        $this->assertInstanceOf(Reservation::class, $this->quota()->reserve($this->provider('a'), MessagePriority::Critical));
    }

    #[Test]
    public function message_is_sent_from_the_provider_domain_with_one_reply_to_and_no_internal_header(): void
    {
        config(['mail_rotation.reply_to' => 'support@nadjitermin.com']);
        $this->mail('critical');

        $email = $this->sent[0]['email'];
        $this->assertSame('mail@a.example.test', $email->getFrom()[0]->getAddress());
        $this->assertSame('NađiTermin', $email->getFrom()[0]->getName());
        $this->assertSame('support@nadjitermin.com', $email->getReplyTo()[0]->getAddress());
        $this->assertFalse($email->getHeaders()->has('X-Mail-Priority'));
        $this->assertSame('mail@a.example.test', $this->sent[0]['envelope']->getSender()->getAddress());
        $this->assertSame('owner@recipient.example.test', $this->sent[0]['envelope']->getRecipients()[0]->getAddress());
    }

    #[Test]
    public function sandbox_provider_is_only_used_outside_production_and_then_exclusively(): void
    {
        $this->useProviders(['a' => ['priority' => 1], 'testing' => ['priority' => 9, 'sandbox' => true, 'production_allowed' => false]]);

        $this->mail();
        $this->assertSame(['a'], $this->sentBy(), 'production never uses the sandbox');

        config(['app.env' => 'local']);
        $this->mail();
        $this->assertSame(['a', 'testing'], $this->sentBy(), 'non-production sends only to the sandbox');
    }

    #[Test]
    public function audit_log_has_no_recipients_or_content(): void
    {
        $logged = [];
        Log::shouldReceive('info')->andReturnUsing(function (string $msg, array $ctx = []) use (&$logged) {
            $logged[] = [$msg, $ctx];
        });
        Log::shouldReceive('warning')->andReturnNull();
        Log::shouldReceive('error')->andReturnNull();
        Log::shouldReceive('getFacadeRoot')->andReturnSelf();

        $this->failWith('a', 1, 'Connection timed out for owner@recipient.example.test');
        $this->mail();

        $this->assertNotEmpty($logged);
        $dump = (string) json_encode($logged);
        $this->assertStringNotContainsString('recipient.example.test', $dump);
        $this->assertStringNotContainsString('hello', $dump);
        $this->assertStringNotContainsString('secret-', $dump);
        $this->assertSame(['provider', 'outcome', 'error_code', 'duration_ms', 'priority'], array_keys($logged[0][1]));
    }

    #[Test]
    public function status_masks_credentials_and_reports_remaining_quota(): void
    {
        $this->useProviders(['a' => ['limits' => ['day' => 10, 'month' => 100]]]);
        $this->mail();
        $this->mail();

        $json = (string) json_encode(app(RotationStatus::class)->providers());
        $this->assertStringNotContainsString('secret-a', $json);
        $this->assertStringNotContainsString('user-a', $json);
        $row = app(RotationStatus::class)->providers()[0];
        $this->assertSame('us******', $row['username']);
        $this->assertSame(8, $row['quota']['day']['remaining']);
        $this->assertSame(98, $row['quota']['month']['remaining']);
        $this->assertStringNotContainsString('secret-a', (string) print_r($this->provider('a'), true));
        $this->assertStringNotContainsString('secret-a', var_export($this->provider('a')->masked(), true));

        Artisan::call('mail:rotation:status');
        $out = Artisan::output();
        $this->assertStringContainsString('2 / 10', $out);
        $this->assertStringNotContainsString('secret-a', $out);
    }

    #[Test]
    public function status_flags_near_limit_providers(): void
    {
        $this->useProviders(['a' => ['limits' => ['day' => 10]]]);
        for ($i = 0; $i < 8; $i++) {
            $this->mail();
        }
        $this->assertTrue(app(RotationStatus::class)->providers()[0]['near_limit']);
        $this->assertTrue(app(RotationStatus::class)->summary()['all_near_limit']);
    }

    #[Test]
    public function manually_disabled_provider_is_skipped(): void
    {
        app(CircuitBreaker::class)->setManuallyDisabled('a', true);
        $this->mail();
        $this->assertSame(['b'], $this->sentBy());

        app(CircuitBreaker::class)->setManuallyDisabled('a', false);
        $this->mail();
        $this->assertSame(['b', 'a'], $this->sentBy());
    }

    #[Test]
    public function dns_check_reports_what_is_missing_and_sends_nothing(): void
    {
        $this->useProviders(['a' => ['dns' => ['spf_include' => 'spf.a.example.test', 'dkim_selectors' => 'sel1,sel2']]]);
        $records = [
            'a.example.test|TXT' => ['v=spf1 include:other.test ~all'],
            'sel1._domainkey.a.example.test|CNAME' => ['sel1.dkim.a.example.test'],
        ];
        $this->app->instance(DnsChecker::class, new DnsChecker(fn (string $h, string $t) => $records["$h|$t"] ?? []));

        $code = Artisan::call('mail:rotation:check', ['--provider' => 'a']);
        $out = Artisan::output();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('SPF lacks include:spf.a.example.test', $out);
        $this->assertStringContainsString('dkim:sel1', $out);
        $this->assertStringContainsString('no TXT/CNAME at sel2._domainkey.a.example.test', $out);
        $this->assertStringContainsString('no DMARC record', $out);
        $this->assertSame([], $this->sent);
    }

    #[Test]
    public function dns_check_passes_when_all_records_exist(): void
    {
        $this->useProviders(['a' => ['dns' => ['spf_include' => 'spf.a.example.test', 'dkim_selectors' => 'sel1']]]);
        $records = [
            'a.example.test|TXT' => ['v=spf1 include:spf.a.example.test ~all'],
            'sel1._domainkey.a.example.test|TXT' => ['v=DKIM1; k=rsa; p=abc'],
            '_dmarc.a.example.test|TXT' => ['v=DMARC1; p=none'],
        ];
        $this->app->instance(DnsChecker::class, new DnsChecker(fn (string $h, string $t) => $records["$h|$t"] ?? []));

        $this->assertSame(0, Artisan::call('mail:rotation:check', ['--provider' => 'a']));
    }
}
