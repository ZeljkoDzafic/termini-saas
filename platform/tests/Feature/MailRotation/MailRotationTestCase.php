<?php

namespace Tests\Feature\MailRotation;

use App\Support\MailRotation\ProviderConfig;
use App\Support\MailRotation\ProviderTransportFactory;
use App\Support\MailRotation\RotatingTransport;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * No network, no database: providers are fake transports, state lives in the array cache.
 * Provider "host" doubles as the key the fake factory uses to find its script.
 */
abstract class MailRotationTestCase extends TestCase
{
    /** @var array<string, list<\Throwable|null>> scripted outcomes per provider (consumed in order, then success) */
    public array $script = [];

    /** @var list<array{provider:string, email:Email, envelope:Envelope}> */
    public array $sent = [];

    /** @var array<string, int> */
    public array $attempts = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-03-10 12:30:00', 'UTC'));
        Cache::store('array')->flush();
        config([
            'cache.default' => 'array', 'mail_rotation.cache_store' => 'array', 'app.env' => 'production',
            'mail_rotation.strategy' => 'priority', 'mail_rotation.safety_margin' => 1.0,
            'mail_rotation.reserved.critical' => 0.0, 'mail_rotation.bulk.enabled' => false,
            'mail_rotation.reply_to' => null, 'mail_rotation.sandbox_exclusive' => true,
            'mail_rotation.circuit.threshold' => 2, 'mail_rotation.circuit.open_seconds' => 300,
            'mail_rotation.lock_wait_seconds' => 0, 'mail_rotation.stats.enabled' => false,
        ]);
        $this->useProviders(['a' => ['priority' => 1], 'b' => ['priority' => 2]]);
        $this->instance(ProviderTransportFactory::class, $this->fakeFactory());
        $this->app->forgetInstance(RotatingTransport::class);
        Mail::purge('rotating');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, array<string, mixed>> $overrides name => config overrides */
    protected function useProviders(array $overrides): void
    {
        $providers = [];
        foreach ($overrides as $name => $o) {
            $providers[$name] = array_replace_recursive([
                'enabled' => true, 'host' => $name, 'port' => 587, 'encryption' => 'tls', 'username' => 'user-'.$name,
                'password' => 'secret-'.$name, 'from_address' => "mail@{$name}.example.test", 'from_name' => 'NađiTermin',
                'limits' => ['day' => null, 'hour' => null, 'month' => null], 'weight' => 1, 'priority' => 100,
                'sandbox' => false, 'production_allowed' => true, 'dns' => ['spf_include' => null, 'dkim_selectors' => ''],
            ], $o);
        }
        config(['mail_rotation.providers' => $providers]);
    }

    protected function fakeFactory(): ProviderTransportFactory
    {
        $test = $this;

        return new class($test) extends ProviderTransportFactory
        {
            public function __construct(private MailRotationTestCase $t) {}

            public function make(ProviderConfig $p): TransportInterface
            {
                $t = $this->t;

                return new class($t, $p->host) implements TransportInterface
                {
                    public function __construct(private MailRotationTestCase $t, private string $name) {}

                    public function send(RawMessage $message, ?Envelope $envelope = null): SentMessage
                    {
                        $this->t->attempts[$this->name] = ($this->t->attempts[$this->name] ?? 0) + 1;
                        $next = $this->t->nextOutcome($this->name);
                        if ($next instanceof \Throwable) {
                            throw $next;
                        }
                        if (! $message instanceof Email) {
                            throw new \LogicException('The rotation sends Symfony Email messages only.');
                        }
                        $this->t->sent[] = ['provider' => $this->name, 'email' => $message, 'envelope' => $envelope ?? Envelope::create($message)];

                        return new SentMessage($message, $envelope ?? Envelope::create($message));
                    }

                    public function __toString(): string
                    {
                        return 'fake://'.$this->name;
                    }
                };
            }
        };
    }

    public function nextOutcome(string $provider): ?\Throwable
    {
        $queue = $this->script[$provider] ?? [];
        $next = array_shift($queue);
        $this->script[$provider] = $queue;

        return $next;
    }

    protected function failWith(string $provider, int $times, string $message = 'Connection timed out', int $code = 0): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->script[$provider][] = new TransportException($message, $code);
        }
    }

    protected function mail(string $priority = 'normal'): void
    {
        Mail::mailer('rotating')->raw('hello', function (Message $m) use ($priority) {
            $m->to('owner@recipient.example.test')->subject('Test');
            $m->getSymfonyMessage()->getHeaders()->addTextHeader('X-Mail-Priority', $priority);
        });
    }

    /** @return list<string> providers in send order */
    protected function sentBy(): array
    {
        return array_column($this->sent, 'provider');
    }
}
