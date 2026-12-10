<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\AppointmentStatus;
use App\Enums\NotificationChannel;
use App\Models\Appointment;
use App\Models\MarketingConsent;
use App\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pozivi na kontrolu (spec 002 PX-20): pacijenti cija je zadnja zavrsena posjeta starija od N
 * mjeseci i koji nemaju nijedan buduci termin, plus slanje poziva kroz postojecu kaskadu kanala.
 *
 * Poruka (sablon `recall_invite`, ReminderMessageComposer) nosi samo naziv ordinacije i link na
 * njen javni profil za zakazivanje — nikad dijagnozu ni proceduru (AGENTS.md pravilo 7).
 * Poziv je marketinska poruka: salje se SAMO uz aktivan marketinski pristanak za namjenu `recall`
 * (zasebna tabela `marketing_consents`); bez njega `invite()` ne salje nista, a lista ga oznacava kao
 * "bez pristanka". Dedup: isti pacijent ne dobija poziv cesce od jednom u RECALL_COOLDOWN_DAYS.
 *
 * @phpstan-type RecallRow array{patient_identity_id: string, consented: bool, label: string, last_visit: CarbonImmutable, last_appointment_id: string, months: int, invited_at: ?CarbonImmutable}
 */
final class RecallInviteService
{
    public const string TEMPLATE = 'recall_invite';

    public const int RECALL_COOLDOWN_DAYS = 30;

    public function __construct(private readonly ReminderChannel $channel) {}

    /**
     * @return list<RecallRow>
     */
    public function due(int $months, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $cutoff = $now->subMonths($months);

        $latest = Appointment::query()
            ->select('patient_identity_id', DB::raw('max(lower(slot)) as last_start'))
            ->where('status', AppointmentStatus::Completed->value)
            ->whereNotNull('patient_identity_id')
            ->groupBy('patient_identity_id')
            ->havingRaw('max(lower(slot)) < ?', [$cutoff->utc()])
            ->get();

        $rows = [];

        foreach ($latest as $row) {
            $patientId = is_string($row->patient_identity_id) ? $row->patient_identity_id : '';

            $hasFuture = Appointment::query()
                ->where('patient_identity_id', $patientId)
                ->whereIn('status', [AppointmentStatus::Requested->value, AppointmentStatus::Confirmed->value, AppointmentStatus::Held->value])
                ->whereRaw('lower(slot) >= ?', [$now->utc()])
                ->exists();

            if ($hasFuture) {
                continue;
            }

            $last = Appointment::query()
                ->with('patientIdentity')
                ->where('patient_identity_id', $patientId)
                ->where('status', AppointmentStatus::Completed->value)
                ->orderByRaw('lower(slot) desc')
                ->first();

            $start = $last?->slot->start;

            if (! $last instanceof Appointment || $start === null) {
                continue;
            }

            $name = $last->patientIdentity !== null ? (EncryptedBinary::decrypt($last->patientIdentity->legal_name_enc) ?? '') : '';
            $invited = NotificationLog::query()
                ->where('patient_identity_id', $patientId)
                ->where('template_key', self::TEMPLATE)
                ->where('status', 'sent')
                ->max('sent_at');

            $rows[] = [
                'patient_identity_id' => $patientId,
                'consented' => $this->hasConsent($patientId),
                'label' => $name !== '' ? $name : substr($patientId, 0, 8),
                'last_visit' => $start,
                'last_appointment_id' => (string) $last->id,
                'months' => (int) $start->diffInMonths($now),
                'invited_at' => is_string($invited) ? CarbonImmutable::parse($invited) : null,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $a['last_visit'] <=> $b['last_visit']);

        return $rows;
    }

    public function hasConsent(string $patientIdentityId): bool
    {
        return MarketingConsent::query()
            ->active()
            ->where('patient_identity_id', $patientIdentityId)
            ->where('purpose', MarketingConsent::PURPOSE_RECALL)
            ->exists();
    }

    /**
     * @return bool true ako je poziv poslat, false ako je preskocen (bez pristanka, nedavno pozvan) ili pao
     */
    public function invite(string $lastAppointmentId, int $cooldownDays = self::RECALL_COOLDOWN_DAYS): bool
    {
        $appointment = Appointment::query()->with(['location', 'organization'])->findOrFail($lastAppointmentId);

        if ($appointment->patient_identity_id === null) {
            return false;
        }

        // Poziv za ponovni termin je marketinska poruka: nijedna bez pristanka, bez izuzetka (ni rucno iz panela).
        if (! $this->hasConsent($appointment->patient_identity_id)) {
            return false;
        }

        $recent = NotificationLog::query()
            ->where('patient_identity_id', $appointment->patient_identity_id)
            ->where('template_key', self::TEMPLATE)
            ->where('status', 'sent')
            ->where('created_at', '>=', CarbonImmutable::now()->subDays($cooldownDays)->toIso8601String())
            ->exists();

        if ($recent) {
            return false;
        }

        $log = NotificationLog::create([
            'organization_id' => $appointment->organization_id,
            'patient_identity_id' => $appointment->patient_identity_id,
            'channel' => NotificationChannel::Sms,
            'template_key' => self::TEMPLATE,
            'status' => 'queued',
        ]);

        try {
            $reference = $this->channel->dispatch($appointment, NotificationChannel::Sms, self::TEMPLATE);
            $log->status = 'sent';
            $log->provider_message_id = $reference->providerMessageId;
            $log->sent_at = $reference->sentAt;

            if ($reference->deliveredChannel !== null) {
                $log->channel = $reference->deliveredChannel;
            }
        } catch (Throwable $failure) {
            $log->status = 'failed';
            $log->error = $failure::class;
        }

        $log->save();

        return $log->status === 'sent';
    }
}
