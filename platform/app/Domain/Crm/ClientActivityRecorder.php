<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\OrganizationPatientRecord;
use Carbon\CarbonImmutable;

/**
 * Odrzava CRM brojace kartona iz dogadjaja termina: zavrsena posjeta (broj posjeta, zadnja posjeta,
 * bodovi) i nedolazak (evidencija + automatska blokada online zakazivanja po pragu biznisa).
 *
 * Blokada je PREPORUKA biznisa, ne kazna: prag je opcion (NULL = samo evidencija i upozorenje osoblju),
 * blokira samo online zakazivanje prijavljenog klijenta, a osoblje je moze ukinuti u kartonu.
 */
final class ClientActivityRecorder
{
    public function __construct(
        private readonly CrmSettingsRepository $settings,
        private readonly LoyaltyService $loyalty,
    ) {}

    public function recordCompleted(Appointment $appointment): void
    {
        $record = $this->record($appointment);

        if (! $record instanceof OrganizationPatientRecord) {
            return;
        }

        $end = $appointment->slot->end;
        $record->visit_count++;
        $record->last_visit_at = $record->last_visit_at !== null && $end !== null && $record->last_visit_at->greaterThan($end) ? $record->last_visit_at : ($end !== null ? CarbonImmutable::instance($end) : CarbonImmutable::now());
        $record->save();

        $this->loyalty->awardVisit($appointment);
    }

    public function recordNoShow(Appointment $appointment): void
    {
        $record = $this->record($appointment);

        if (! $record instanceof OrganizationPatientRecord) {
            return;
        }

        $record->no_show_count++;
        $record->last_no_show_at = CarbonImmutable::now();

        $settings = $this->settings->forOrganization($appointment->organization_id);
        $threshold = $settings->no_show_block_threshold;

        if ($threshold !== null && ! $record->online_booking_blocked && $this->recentNoShows($appointment, $settings->no_show_window_days) >= $threshold) {
            $record->online_booking_blocked = true;
            $record->booking_block_reason = 'auto:no_show';
        }

        $record->save();
    }

    private function record(Appointment $appointment): ?OrganizationPatientRecord
    {
        if ($appointment->patient_identity_id === null) {
            return null;
        }

        return OrganizationPatientRecord::query()->where('patient_identity_id', $appointment->patient_identity_id)->first();
    }

    /** Nedolasci u prozoru biznisa (ukljucujuci upravo evidentirani; status je vec `no_show`). */
    private function recentNoShows(Appointment $appointment, int $windowDays): int
    {
        return Appointment::query()
            ->where('patient_identity_id', $appointment->patient_identity_id)
            ->where('status', AppointmentStatus::NoShow->value)
            ->whereRaw('lower(slot) >= ?', [CarbonImmutable::now()->subDays($windowDays)->utc()->toIso8601String()])
            ->count();
    }
}
