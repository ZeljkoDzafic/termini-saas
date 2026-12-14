<?php

namespace App\Support\MailRotation;

use App\Support\MailRotation\Exceptions\AllProvidersUnavailableException;
use App\Support\MailRotation\Exceptions\DeliveryRejectedException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * The rotation core: pick the next provider with quota whose circuit is closed, send, fail over.
 * Never logs recipients, subjects or bodies: provider, outcome, error code, duration, class only.
 */
class MailRotator
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly ProviderSelector $selector,
        private readonly QuotaStore $quota,
        private readonly CircuitBreaker $breaker,
        private readonly ProviderTransportFactory $transports,
        private readonly StatsRecorder $stats,
    ) {}

    public function send(Email $email, Envelope $envelope): string
    {
        $priority = MessagePriority::fromEmail($email);

        if ($priority === MessagePriority::Bulk && ! config('mail_rotation.bulk.enabled', false)) {
            $this->audit('-', 'rejected_bulk_disabled', null, 0, $priority);
            throw new DeliveryRejectedException('Bulk mail is disabled on the rotating mailer (mail_rotation.bulk.enabled).');
        }

        $reasons = [];
        $waits = [];
        $rejected = null;
        $attempted = 0;

        foreach ($this->selector->order($this->registry->eligible()) as $p) {
            if ($this->breaker->isManuallyDisabled($p->name)) {
                $reasons[$p->name] = 'manually_disabled';

                continue;
            }
            if (($wait = $this->breaker->retryIn($p->name)) !== null) {
                $reasons[$p->name] = 'circuit_open';
                $waits[] = $wait;

                continue;
            }
            $reservation = $this->quota->reserve($p, $priority);
            if ($reservation instanceof Denial) {
                $reasons[$p->name] = $reservation->reason;
                if ($reservation->retryAfter !== null) {
                    $waits[] = $reservation->retryAfter;
                }

                continue;
            }

            $attempted++;
            $started = hrtime(true);
            try {
                $messageId = $this->dispatch($p, $email, $envelope);
            } catch (\Throwable $e) {
                $this->quota->release($reservation);
                $ms = (int) ((hrtime(true) - $started) / 1e6);
                $kind = ErrorClassifier::kind($e);
                $code = ErrorClassifier::code($e);
                $this->audit($p->name, 'failed_'.$kind, $code, $ms, $priority);
                if ($kind === 'rejected') {
                    $rejected = $e; // message-specific: does not say anything about provider health

                    continue;
                }
                $this->breaker->recordFailure($p->name, $kind, $code);
                $reasons[$p->name] = 'error_'.$kind;
                if (($w = $this->breaker->retryIn($p->name)) !== null) {
                    $waits[] = $w;
                } else {
                    $waits[] = Cast::int(config('mail_rotation.min_retry_seconds', 30));
                }

                continue;
            }

            $this->breaker->recordSuccess($p->name);
            $this->audit($p->name, 'sent', null, (int) ((hrtime(true) - $started) / 1e6), $priority);
            $this->alert($p);

            return $messageId;
        }

        // Every attempted provider answered "this message is not acceptable": retrying elsewhere or later won't help.
        if ($rejected !== null && $reasons === []) {
            throw new DeliveryRejectedException('Message rejected by provider(s) (code '.ErrorClassifier::code($rejected).').', 0, $rejected);
        }

        $retry = $waits === []
            ? Cast::int(config('mail_rotation.retry_after_fallback_seconds', 300))
            : max(Cast::int(config('mail_rotation.min_retry_seconds', 30)), min($waits));
        $this->alertAllExhausted($reasons);
        $this->audit('-', 'all_unavailable', null, 0, $priority);

        throw new AllProvidersUnavailableException($retry, $reasons);
    }

    private function dispatch(ProviderConfig $p, Email $email, Envelope $envelope): string
    {
        $copy = clone $email;
        $copy->getHeaders()->remove(MessagePriority::HEADER);

        // Per-provider verified sender domain; envelope sender must match it (SPF/DKIM alignment).
        $name = $p->fromName !== '' ? $p->fromName : ($email->getFrom()[0]->getName());
        $copy->from(new Address($p->fromAddress, $name));
        $replyTo = config('mail_rotation.reply_to');
        if (is_string($replyTo) && $replyTo !== '' && $copy->getReplyTo() === []) {
            $copy->replyTo($replyTo);
        }

        $sent = $this->transports->make($p)->send($copy, new Envelope(new Address($p->fromAddress), $envelope->getRecipients()));

        return $sent?->getMessageId() ?? '';
    }

    private function audit(string $provider, string $outcome, ?string $code, int $ms, MessagePriority $priority): void
    {
        $this->stats->record($provider, $outcome, $priority, $ms);
        $channel = config('mail_rotation.log_channel');
        $context = [
            'provider' => $provider,
            'outcome' => $outcome,
            'error_code' => $code,
            'duration_ms' => $ms,
            'priority' => $priority->value,
        ];
        if (is_string($channel) && $channel !== '') {
            Log::channel($channel)->info('mail_rotation.send', $context);
        } else {
            Log::info('mail_rotation.send', $context);
        }
    }

    /** Warn once per provider/period/bucket when usage passes the threshold (default 80%). */
    private function alert(ProviderConfig $p): void
    {
        $threshold = Cast::float(config('mail_rotation.alert_threshold', 0.8));
        $store = $this->quota->store();
        foreach (QuotaStore::PERIODS as $period) {
            $limit = $p->limits[$period] ?? null;
            if ($limit === null || $this->quota->used($p, $period) / $limit < $threshold) {
                continue;
            }
            if ($store->add('mailrot:alert:'.$p->name.':'.$period.':'.$this->quota->bucket($p, $period), 1, 90000)) {
                Log::warning('mail_rotation.quota_warning', ['provider' => $p->name, 'period' => $period, 'threshold' => $threshold]);
            }
        }

        $eligible = $this->registry->eligible();
        if ($eligible !== [] && count(array_filter($eligible, fn ($e) => $this->quota->usageRatio($e) >= $threshold)) === count($eligible)
            && Cache::store(Cast::nullableString(config('mail_rotation.cache_store')))->add('mailrot:alert:all_near_limit', 1, 3600)) {
            Log::warning('mail_rotation.all_providers_near_limit', ['threshold' => $threshold]);
        }
    }

    /** @param array<string, string> $reasons */
    private function alertAllExhausted(array $reasons): void
    {
        if ($this->quota->store()->add('mailrot:alert:all_unavailable', 1, 900)) {
            Log::error('mail_rotation.all_providers_unavailable', ['reasons' => $reasons]);
        }
    }
}
