<?php

namespace App\Domain\Scheduling;

use App\Mail\BookingConfirmationMail;
use App\Models\Booking;
use App\Models\BookingEvent;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\StaffSchedule;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class BookingService
{
    /**
     * @return array<int, array{starts_at:string,ends_at:string,staff_profile_id:int|null}>
     */
    public function availableSlots(int $organizationId, int $locationId, int $serviceId, string $date, ?int $staffProfileId = null): array
    {
        $service = Service::query()->where('organization_id', $organizationId)->findOrFail($serviceId);
        $org = Organization::query()->findOrFail($organizationId);
        $day = CarbonImmutable::parse($date, $org->timezone ?? config('app.timezone'));
        $dow = (int) $day->dayOfWeek; // 0 Sun

        $staffQuery = StaffProfile::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->where('is_bookable', true)
            ->whereHas('services', fn ($q) => $q->where('services.id', $serviceId))
            ->whereHas('locations', fn ($q) => $q->where('locations.id', $locationId));

        if ($staffProfileId) {
            $staffQuery->where('id', $staffProfileId);
        }
        $staffMembers = $staffQuery->get();
        $slots = [];

        foreach ($staffMembers as $staff) {
            $schedules = StaffSchedule::query()
                ->where('organization_id', $organizationId)
                ->where('staff_profile_id', $staff->id)
                ->where('day_of_week', $dow)
                ->where(function ($q) use ($locationId) {
                    $q->whereNull('location_id')->orWhere('location_id', $locationId);
                })
                ->get();

            foreach ($schedules as $schedule) {
                $cursor = $day->setTimeFromTimeString($schedule->starts_at);
                $endOfDay = $day->setTimeFromTimeString($schedule->ends_at);
                $duration = (int) $service->duration_minutes + (int) $service->buffer_before_minutes + (int) $service->buffer_after_minutes;

                while ($cursor->addMinutes($duration)->lte($endOfDay)) {
                    $start = $cursor->addMinutes((int) $service->buffer_before_minutes);
                    $end = $start->addMinutes((int) $service->duration_minutes);
                    $blockStart = $cursor;
                    $blockEnd = $cursor->addMinutes($duration);

                    if ($blockStart->lt(now()->addMinutes((int) ($org->booking_min_notice_minutes ?? 0)))) {
                        $cursor = $cursor->addMinutes(15);

                        continue;
                    }
                    if ($blockStart->gt(now()->addDays((int) ($org->booking_max_advance_days ?? 365)))) {
                        $cursor = $cursor->addMinutes(15);

                        continue;
                    }

                    $conflict = Booking::query()
                        ->where('organization_id', $organizationId)
                        ->where('staff_profile_id', $staff->id)
                        ->blocking()
                        ->where('starts_at', '<', $blockEnd)
                        ->where('ends_at', '>', $blockStart)
                        ->exists();

                    $timeOff = TimeOff::query()
                        ->where('organization_id', $organizationId)
                        ->where(function ($q) use ($staff) {
                            $q->whereNull('staff_profile_id')->orWhere('staff_profile_id', $staff->id);
                        })
                        ->where('starts_at', '<', $blockEnd)
                        ->where('ends_at', '>', $blockStart)
                        ->exists();

                    if (! $conflict && ! $timeOff) {
                        $slots[] = [
                            'starts_at' => $start->toIso8601String(),
                            'ends_at' => $end->toIso8601String(),
                            'staff_profile_id' => $staff->id,
                        ];
                    }

                    $cursor = $cursor->addMinutes(15); // step
                }
            }
        }

        usort($slots, fn ($a, $b) => strcmp($a['starts_at'].$a['staff_profile_id'], $b['starts_at'].$b['staff_profile_id']));

        return $slots;
    }

    /** @param array<string,mixed> $data */
    public function create(array $data, ?int $actorUserId = null): Booking
    {
        return DB::transaction(function () use ($data, $actorUserId) {
            $org = Organization::query()->findOrFail($data['organization_id']);
            $service = Service::query()->where('organization_id', $org->id)->findOrFail($data['service_id']);
            $start = CarbonImmutable::parse($data['starts_at']);
            $end = ! empty($data['ends_at'])
                ? CarbonImmutable::parse($data['ends_at'])
                : $start->addMinutes((int) $service->duration_minutes);

            if ($end->lte($start)) {
                throw ValidationException::withMessages(['ends_at' => 'End time must be after start time.']);
            }

            $minNotice = (int) ($org->booking_min_notice_minutes ?? 0);
            $maxAdvance = (int) ($org->booking_max_advance_days ?? 365);
            if ($start->lt(now()->addMinutes($minNotice))) {
                throw ValidationException::withMessages(['starts_at' => 'Termin je preblizu trenutnom vremenu.']);
            }
            if ($start->gt(now()->addDays($maxAdvance))) {
                throw ValidationException::withMessages(['starts_at' => 'Termin je predaleko u budućnosti.']);
            }

            if (! empty($data['idempotency_key'])) {
                $existing = Booking::query()
                    ->where('organization_id', $org->id)
                    ->where('idempotency_key', $data['idempotency_key'])
                    ->first();
                if ($existing) {
                    return $existing;
                }
            }

            if (! empty($data['staff_profile_id'])) {
                $conflict = Booking::query()
                    ->where('organization_id', $org->id)
                    ->where('staff_profile_id', $data['staff_profile_id'])
                    ->blocking()
                    ->where('starts_at', '<', $end)
                    ->where('ends_at', '>', $start)
                    ->lockForUpdate()
                    ->exists();

                if ($conflict) {
                    throw ValidationException::withMessages(['starts_at' => 'Odabrani termin više nije slobodan.']);
                }
            }

            $booking = Booking::create([
                'organization_id' => $org->id,
                'location_id' => $data['location_id'],
                'client_id' => $data['client_id'] ?? null,
                'staff_profile_id' => $data['staff_profile_id'] ?? null,
                'service_id' => $service->id,
                'starts_at' => $start,
                'ends_at' => $end,
                'status' => $data['status'] ?? 'confirmed',
                'source' => $data['source'] ?? 'admin',
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'price_cents_snapshot' => $service->price_cents ?? $service->price_from_cents,
                'currency' => $service->currency ?? 'BAM',
                'notes_internal' => $data['notes_internal'] ?? null,
                'client_note' => $data['client_note'] ?? null,
                'created_by' => $actorUserId,
            ]);

            BookingEvent::create([
                'organization_id' => $booking->organization_id,
                'booking_id' => $booking->id,
                'actor_user_id' => $actorUserId,
                'type' => 'created',
                'old_values' => null,
                'new_values' => $booking->only(['status', 'starts_at', 'ends_at', 'staff_profile_id', 'service_id', 'client_id']),
                'created_at' => now(),
            ]);

            $booking->loadMissing(['client', 'organization', 'service', 'staffProfile', 'location']);
            if ($booking->client?->email) {
                try {
                    Mail::to($booking->client->email)->send(new BookingConfirmationMail($booking));
                    NotificationLog::create([
                        'organization_id' => $booking->organization_id,
                        'booking_id' => $booking->id,
                        'channel' => 'email',
                        'status' => 'sent',
                        'recipient_masked' => preg_replace('/(^.).*(@.*$)/', '$1***$2', (string) $booking->client->email),
                        'template_key' => 'booking_confirmation',
                        'sent_at' => now(),
                    ]);
                } catch (\Throwable $e) {
                    NotificationLog::create([
                        'organization_id' => $booking->organization_id,
                        'booking_id' => $booking->id,
                        'channel' => 'email',
                        'status' => 'failed',
                        'recipient_masked' => preg_replace('/(^.).*(@.*$)/', '$1***$2', (string) $booking->client->email),
                        'template_key' => 'booking_confirmation',
                        'error' => mb_substr($e->getMessage(), 0, 500),
                    ]);
                }
            }

            return $booking;
        });
    }

    public function cancel(Booking $booking, ?int $actorUserId = null, ?string $reason = null, bool $enforcePolicy = false): Booking
    {
        if ($booking->status === 'cancelled') {
            return $booking;
        }

        if ($enforcePolicy) {
            $org = $booking->organization;
            $minNotice = (int) ($org?->cancel_min_notice_minutes ?? 0);
            if ($booking->starts_at && $booking->starts_at->lt(now()->addMinutes($minNotice))) {
                throw ValidationException::withMessages(['booking' => 'Otkazivanje više nije moguće prema pravilima biznisa.']);
            }
        }

        $old = $booking->status;
        $booking->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancelled_by' => $actorUserId,
            'cancel_reason' => $reason,
        ]);

        BookingEvent::create([
            'organization_id' => $booking->organization_id,
            'booking_id' => $booking->id,
            'actor_user_id' => $actorUserId,
            'type' => 'cancelled',
            'old_values' => ['status' => $old],
            'new_values' => ['status' => 'cancelled', 'cancel_reason' => $reason],
            'created_at' => now(),
        ]);

        return $booking->fresh();
    }
}
