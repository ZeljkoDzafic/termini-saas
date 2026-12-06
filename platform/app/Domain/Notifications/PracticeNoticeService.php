<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Scheduling\ReminderChannel;
use App\Enums\AppointmentStatus;
use App\Enums\NotificationChannel;
use App\Jobs\SendPracticeNotice;
use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Models\PracticeNotice;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Obavjestenje ordinacije pacijentima. Primaoci: 'all' = pacijenti sa bar jednim terminom u
 * zadnje 2 godine ili buducim terminom; 'upcoming' = pacijenti sa terminom u zadatom periodu
 * (npr. neradni dan). Jedna poruka po pacijentu, kroz kaskadu kanala (opt-in, kao podsjetnici).
 */
final class PracticeNoticeService
{
    public const string TEMPLATE = 'practice_notice';

    public function __construct(
        private readonly ReminderChannel $channel,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Po jedan "kontekst" termin za svakog pacijenta (najnoviji), jer kanal salje uz termin.
     *
     * @return Collection<int, Appointment>
     */
    public function recipients(string $audience, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Collection
    {
        $query = Appointment::query()->whereNotNull('patient_identity_id');

        if ($audience === 'upcoming' && $from !== null && $to !== null) {
            $query->whereIn('status', [AppointmentStatus::Confirmed->value, AppointmentStatus::Requested->value])
                ->whereRaw('lower(slot) >= ? and lower(slot) < ?', [$from->startOfDay()->utc(), $to->endOfDay()->utc()]);
        } else {
            $query->whereRaw('lower(slot) >= ?', [CarbonImmutable::now()->subYears(2)->utc()])
                ->where('status', '!=', AppointmentStatus::Cancelled->value);
        }

        return $query->orderByRaw('lower(slot) desc')->get()->unique('patient_identity_id')->values();
    }

    public function queue(PracticeNotice $notice): void
    {
        $this->audit->record(new AuditEvent(
            action: 'practice_notice.queued',
            resourceType: 'practice_notices',
            resourceId: $notice->id,
            patientIdentityId: null,
            purpose: 'administration',
            consentGrantId: null,
            result: 'success',
            context: ['audience' => $notice->audience, 'recipients' => $notice->recipients],
            actorUserId: $notice->created_by_user_id,
            actingOrganizationId: $notice->organization_id,
        ));

        SendPracticeNotice::dispatch($notice->id, $notice->organization_id);
    }

    public function deliver(PracticeNotice $notice): void
    {
        $notice->forceFill(['status' => 'sending'])->save();
        $sent = 0;

        foreach ($this->recipients($notice->audience, $notice->range_from, $notice->range_to) as $appointment) {
            $log = NotificationLog::create([
                'organization_id' => $notice->organization_id,
                'patient_identity_id' => $appointment->patient_identity_id,
                'channel' => NotificationChannel::Sms,
                'template_key' => self::TEMPLATE,
                'status' => 'queued',
            ]);

            try {
                $reference = $this->channel->dispatch($appointment->loadMissing(['location', 'organization']), NotificationChannel::Sms, self::TEMPLATE.':'.$notice->id);
                $log->status = 'sent';
                $log->provider_message_id = $reference->providerMessageId;
                $log->sent_at = $reference->sentAt;

                if ($reference->deliveredChannel !== null) {
                    $log->channel = $reference->deliveredChannel;
                }

                $sent++;
            } catch (Throwable $failure) {
                $log->status = 'failed';
                $log->error = $failure::class;
            }

            $log->save();
        }

        $notice->forceFill(['status' => 'done', 'sent' => $sent])->save();
    }
}
