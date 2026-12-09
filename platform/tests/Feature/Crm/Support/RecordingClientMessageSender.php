<?php

declare(strict_types=1);

namespace Tests\Feature\Crm\Support;

use App\Domain\Messaging\ClientMessageSender;
use App\Domain\Notifications\OutboundMessage;
use App\Models\PatientIdentity;

/**
 * Fake za ClientMessageSender: pamti sta bi bilo poslato (bez ikakvog kanala/HTTP poziva).
 */
final class RecordingClientMessageSender implements ClientMessageSender
{
    /** @var list<array{organization: string, patient: string, template: string, text: string}> */
    public array $sent = [];

    public bool $succeed = true;

    public function send(string $organizationId, PatientIdentity $patient, OutboundMessage $message, string $templateKey): bool
    {
        if (! $this->succeed) {
            return false;
        }

        $this->sent[] = ['organization' => $organizationId, 'patient' => $patient->id, 'template' => $templateKey, 'text' => $message->text];

        return true;
    }
}
