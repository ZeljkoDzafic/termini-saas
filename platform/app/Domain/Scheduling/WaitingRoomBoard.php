<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use Carbon\CarbonImmutable;

/**
 * Cekaonica uzivo (spec 002 PX-15): danasnji termini lokacije po fazama.
 *
 *   expected    — potvrdjen, jos nije stigao
 *   waiting     — stigao (checked_in)
 *   with_doctor — u toku (in_progress)
 *   done        — zavrsen danas
 *
 * `$withNames = false` je rezim za TV ekran: umjesto imena samo inicijali (Ustav §7, minimizacija),
 * bez usluge i bez stomatologa. Pozivalac mora vec biti u tenant kontekstu (BelongsToTenant + RLS).
 *
 * @phpstan-type BoardCard array{id: string, time: string, start: CarbonImmutable, label: string, initials: string, service: ?string, provider: ?string, status: string, since_minutes: ?int}
 * @phpstan-type Board array{expected: list<BoardCard>, waiting: list<BoardCard>, with_doctor: list<BoardCard>, done: list<BoardCard>}
 */
final class WaitingRoomBoard
{
    /**
     * @return Board
     */
    public function for(Location $location, bool $withNames, ?CarbonImmutable $now = null, ?string $providerId = null): array
    {
        $now ??= CarbonImmutable::now();
        $dayStart = $now->setTimezone($location->timezone)->startOfDay();

        $appointments = Appointment::query()
            ->with($withNames ? ['patientIdentity', 'service', 'provider'] : ['patientIdentity'])
            ->where('location_id', $location->id)
            ->when($providerId !== null, fn ($query) => $query->where('provider_id', $providerId))
            ->whereIn('status', [
                AppointmentStatus::Confirmed->value,
                AppointmentStatus::CheckedIn->value,
                AppointmentStatus::InProgress->value,
                AppointmentStatus::Completed->value,
            ])
            ->whereRaw('lower(slot) >= ? and lower(slot) < ?', [$dayStart->utc(), $dayStart->addDay()->utc()])
            ->orderByRaw('lower(slot)')
            ->get();

        $board = ['expected' => [], 'waiting' => [], 'with_doctor' => [], 'done' => []];

        foreach ($appointments as $appointment) {
            $start = $appointment->slot->start;

            if ($start === null) {
                continue;
            }

            $name = $appointment->patientIdentity !== null ? (EncryptedBinary::decrypt($appointment->patientIdentity->legal_name_enc) ?? '') : '';
            $column = match ($appointment->status) {
                AppointmentStatus::CheckedIn => 'waiting',
                AppointmentStatus::InProgress => 'with_doctor',
                AppointmentStatus::Completed => 'done',
                default => 'expected',
            };

            $board[$column][] = [
                'id' => (string) $appointment->id,
                'time' => $start->setTimezone($location->timezone)->format('H:i'),
                'start' => $start,
                'label' => $withNames ? ($name !== '' ? $name : '—') : self::initials($name),
                'initials' => self::initials($name),
                'service' => $withNames ? ($appointment->service->name ?? null) : null,
                'provider' => $withNames ? ($appointment->provider->display_name ?? null) : null,
                'status' => $appointment->status->value,
                'since_minutes' => $column === 'expected' || $column === 'done' ? null : max(0, (int) $start->diffInMinutes($now, false)),
            ];
        }

        return $board;
    }

    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(static fn (string $w): string => mb_strtoupper(mb_substr($w, 0, 1)).'.', array_slice($words, 0, 2));

        return $letters === [] ? '—' : implode(' ', $letters);
    }
}
