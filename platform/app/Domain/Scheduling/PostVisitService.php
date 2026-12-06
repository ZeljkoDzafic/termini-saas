<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\AppointmentStatus;
use App\Enums\NotificationChannel;
use App\Models\Appointment;
use App\Models\NotificationLog;
use App\Models\Review;
use Carbon\CarbonImmutable;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Poslije posjete (spec 002, analiza konkurencije): zahvalnica sa potpisanim linkom za ocjenu,
 * jednom po terminu, 2-48 sati nakon zavrsetka. Upute nakon zahvata i Google recenzija su na
 * stranici iza linka, ne u poruci (pravilo 7).
 */
final class PostVisitService
{
    public const string TEMPLATE = 'post_visit';

    public const int LINK_DAYS = 14;

    public function __construct(
        private readonly ReminderChannel $channel,
        private readonly UrlGenerator $urls,
    ) {}

    public function link(Appointment $appointment): string
    {
        return $this->urls->temporarySignedRoute('review.form', CarbonImmutable::now()->addDays(self::LINK_DAYS), [
            'organization' => $appointment->organization_id,
            'appointment' => $appointment->id,
        ]);
    }

    /**
     * Zavrseni termini trenutne ordinacije kojima jos nije poslana zahvalnica.
     *
     * @return Collection<int, Appointment>
     */
    public function due(?CarbonImmutable $now = null): Collection
    {
        $now ??= CarbonImmutable::now();

        return Appointment::query()
            ->where('status', AppointmentStatus::Completed->value)
            ->whereNotNull('patient_identity_id')
            ->whereRaw('upper(slot) <= ? and upper(slot) >= ?', [$now->subHours(2)->utc(), $now->subHours(48)->utc()])
            ->get()
            ->reject(fn (Appointment $a): bool => Review::query()->where('appointment_id', $a->id)->exists()
                || NotificationLog::query()
                    ->where('patient_identity_id', $a->patient_identity_id)
                    ->where('template_key', self::TEMPLATE)
                    ->where('created_at', '>=', ($a->slot->start ?? $now)->subDays(2)->toIso8601String())
                    ->exists())
            ->values();
    }

    public function send(Appointment $appointment): bool
    {
        if ($appointment->patient_identity_id === null) {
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
            $reference = $this->channel->dispatch($appointment->loadMissing(['location', 'organization']), NotificationChannel::Sms, self::TEMPLATE);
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
