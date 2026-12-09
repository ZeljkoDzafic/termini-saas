<?php

declare(strict_types=1);

namespace App\Domain\Messaging;

use App\Domain\Crm\ClientSegmentResolver;
use App\Domain\Notifications\OutboundMessage;
use App\Jobs\SendBulkMessage;
use App\Models\BulkMessage;
use App\Models\ClientSegment;
use App\Models\Organization;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Collection;

/**
 * Masovna obavijest segmentu klijenata. UVIJEK samo klijentima sa pristankom za marketing
 * (marketing_only se namece bez obzira na pravila segmenta) i samo kroz kanale koje je klijent odobrio
 * (kaskada). Slanje ide u pozadini (SendBulkMessage); ovdje se racuna publika i evidentira ishod.
 */
final class BulkMessageService
{
    public const string TEMPLATE = 'bulk_message';

    public function __construct(
        private readonly ClientSegmentResolver $segments,
        private readonly ClientMessageSender $sender,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return Collection<int, OrganizationPatientRecord>
     */
    public function audience(ClientSegment $segment): Collection
    {
        return $this->segments->resolve([...$segment->rules, 'marketing_only' => true]);
    }

    public function queue(ClientSegment $segment, string $body, ?string $userId): BulkMessage
    {
        $body = trim($body);
        $bulk = BulkMessage::create([
            'organization_id' => $segment->organization_id,
            'segment_id' => $segment->id,
            'body' => $body,
            'status' => 'queued',
            'recipients' => $this->audience($segment)->count(),
            'created_by_user_id' => $userId,
        ]);

        $this->audit->record(new AuditEvent(
            action: 'bulk_message.queued',
            resourceType: 'bulk_messages',
            resourceId: $bulk->id,
            patientIdentityId: null,
            purpose: 'marketing',
            consentGrantId: null,
            result: 'success',
            context: ['segment_id' => $segment->id, 'recipients' => $bulk->recipients],
            actorUserId: $userId,
            actingOrganizationId: $bulk->organization_id,
        ));

        SendBulkMessage::dispatch($bulk->id, $bulk->organization_id);

        return $bulk;
    }

    /** Pokrece se u tenant kontekstu (job). Vraca broj poslatih. */
    public function deliver(BulkMessage $bulk): int
    {
        if ($bulk->status !== 'queued') {
            return 0;
        }

        $segment = $bulk->segment_id !== null ? ClientSegment::query()->find($bulk->segment_id) : null;
        $organization = Organization::query()->find($bulk->organization_id);

        if (! $segment instanceof ClientSegment || ! $organization instanceof Organization) {
            $bulk->forceFill(['status' => 'done', 'completed_at' => now()])->save();

            return 0;
        }

        $bulk->forceFill(['status' => 'sending'])->save();
        $name = trim((string) ($organization->public_name ?? $organization->legal_name));
        $text = str_replace(':practice', $name, $bulk->body);
        $sent = 0;
        $failed = 0;

        foreach ($this->audience($segment) as $record) {
            $patient = PatientIdentity::query()->with('user')->find($record->patient_identity_id);

            if (! $patient instanceof PatientIdentity) {
                continue;
            }

            if ($this->sender->send($bulk->organization_id, $patient, new OutboundMessage(self::TEMPLATE, $name.': '.$text, [$name, $text]), self::TEMPLATE)) {
                $sent++;
            } else {
                $failed++;
            }
        }

        $bulk->forceFill(['status' => 'done', 'sent' => $sent, 'failed' => $failed, 'completed_at' => now()])->save();

        return $sent;
    }
}
