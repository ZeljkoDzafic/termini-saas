<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Domain\Notifications\MessageDispatchReference;
use App\Domain\Notifications\MessagingChannel;
use App\Domain\Notifications\OutboundMessage;
use App\Enums\NotificationChannel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Testni/no-op messaging kanal — NIKAD ne pravi mrezni poziv (isti obrazac kao
 * App\Domain\Billing\NullFiscalizationAdapter i App\Domain\Notifications\Channels\NullReminderChannel). Vraca
 * sintetsku lokalnu referencu (`local-<uuid>`, isti oblik kao NullReminderChannel) i ne salje niti
 * loguje nikakav sadrzaj poruke.
 *
 * Cemu sluzi kad kaskada vec preskace nekonfigurisane kanale: lokalno/staging okruzenje moze
 * postaviti `notifications.channels.sms.driver = 'null'` i dobiti kaskadu koja se uredno zavrsi
 * uspjehom (i upise notification_log red) bez ijednog stvarnog SMS-a — inace bi svaki podsjetnik u
 * developmentu padao na AllChannelsFailedException i zamaskirao stvarne greske.
 *
 * `isConfigured()` je uvijek true jer nema sta da se konfigurise; ukljucivanje/iskljucivanje ide
 * kroz per-kanal `enabled` flag u config/notifications.php, kao i za stvarne kanale.
 */
final readonly class NullMessagingChannel implements MessagingChannel
{
    public function __construct(
        private NotificationChannel $channel = NotificationChannel::Sms,
    ) {}

    public function key(): string
    {
        return $this->channel->value;
    }

    public function notificationChannel(): NotificationChannel
    {
        return $this->channel;
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function send(string $recipient, OutboundMessage $message): MessageDispatchReference
    {
        return new MessageDispatchReference(
            providerMessageId: 'local-'.Str::uuid()->toString(),
            sentAt: CarbonImmutable::now(),
        );
    }
}
