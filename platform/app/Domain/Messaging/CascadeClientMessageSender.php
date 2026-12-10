<?php

declare(strict_types=1);

namespace App\Domain\Messaging;

use App\Domain\Notifications\ChannelCascade;
use App\Domain\Notifications\OutboundMessage;
use App\Enums\NotificationChannel;
use App\Models\NotificationLog;
use App\Models\PatientIdentity;
use Throwable;

/**
 * Salje kroz postojecu messaging kaskadu (telegram -> viber -> whatsapp -> sms). Kanal koji klijent
 * nije odobrio (opt-in) kaskada preskace; bez ijednog dostupnog kanala poruka nije poslata i to se
 * vidi u notification_log kao `failed`, ne tiho.
 */
final readonly class CascadeClientMessageSender implements ClientMessageSender
{
    public function __construct(private ChannelCascade $cascade) {}

    public function send(string $organizationId, PatientIdentity $patient, OutboundMessage $message, string $templateKey): bool
    {
        $log = NotificationLog::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patient->id,
            'channel' => NotificationChannel::Sms,
            'template_key' => $templateKey,
            'status' => 'queued',
        ]);

        try {
            $result = $this->cascade->dispatch($patient, $message);
            $log->status = 'sent';
            $log->channel = $result->channel;
            $log->provider_message_id = $result->reference->providerMessageId;
            $log->sent_at = $result->reference->sentAt;
        } catch (Throwable $failure) {
            $log->status = 'failed';
            $log->error = $failure::class;
        }

        $log->save();

        return $log->status === 'sent';
    }
}
