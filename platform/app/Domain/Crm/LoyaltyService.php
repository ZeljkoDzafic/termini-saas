<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Events\LoyaltyPointsRedeemed;
use App\Models\Appointment;
use App\Models\LoyaltyLedgerEntry;
use App\Models\OrganizationPatientRecord;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Program lojalnosti (bodovi). Dnevnik `loyalty_ledger` je izvor istine (samo dopisivanje);
 * `organization_patient_records.loyalty_points` je keširan zbir koji se mijenja ISKLJUCIVO ovdje,
 * pod zakljucavanjem reda kartona. Nagrada za posjetu je jednokratna po terminu (jedinstven indeks).
 *
 * Unovcenje bodova (popust/besplatna usluga) NAMJERNO nije vezano za naplatu: servis samo skida
 * bodove i emituje LoyaltyPointsRedeemed. Billing domen (paralelna grana: planovi, paketi, bonovi)
 * se kaci na taj event i primjenjuje popust — vidi docs/product/CRM-KONKURENCIJA.md "Hook-ovi".
 */
final class LoyaltyService
{
    public function __construct(private readonly CrmSettingsRepository $settings) {}

    /** Bodovi za zavrsenu posjetu; null kad je program iskljucen, nema klijenta ili je vec dodijeljeno. */
    public function awardVisit(Appointment $appointment): ?LoyaltyLedgerEntry
    {
        $settings = $this->settings->forOrganization($appointment->organization_id);

        if (! $settings->loyalty_enabled || $settings->loyalty_points_per_visit <= 0 || $appointment->patient_identity_id === null) {
            return null;
        }

        $record = OrganizationPatientRecord::query()->where('patient_identity_id', $appointment->patient_identity_id)->first();

        if (! $record instanceof OrganizationPatientRecord) {
            return null;
        }

        try {
            return $this->apply($record, $settings->loyalty_points_per_visit, 'visit', null, null, $appointment->id);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    public function award(OrganizationPatientRecord $record, int $points, string $reason, ?string $note = null, ?string $userId = null): LoyaltyLedgerEntry
    {
        if ($points <= 0 || ! in_array($reason, ['manual', 'birthday'], true)) {
            throw new InvalidArgumentException('Dodjela traži pozitivan broj bodova i razlog manual/birthday.');
        }

        return $this->apply($record, $points, $reason, $note, $userId, null);
    }

    /**
     * @throws InsufficientLoyaltyPointsException
     */
    public function redeem(OrganizationPatientRecord $record, int $points, ?string $note = null, ?string $userId = null): LoyaltyLedgerEntry
    {
        if ($points <= 0) {
            throw new InvalidArgumentException('Unovčenje traži pozitivan broj bodova.');
        }

        $entry = $this->apply($record, -$points, 'redeem', $note, $userId, null);
        event(new LoyaltyPointsRedeemed($record->organization_id, $record->patient_identity_id, $points, $entry->id));

        return $entry;
    }

    private function apply(OrganizationPatientRecord $record, int $delta, string $reason, ?string $note, ?string $userId, ?string $appointmentId): LoyaltyLedgerEntry
    {
        return DB::transaction(function () use ($record, $delta, $reason, $note, $userId, $appointmentId): LoyaltyLedgerEntry {
            $locked = OrganizationPatientRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();

            if ($locked->loyalty_points + $delta < 0) {
                throw new InsufficientLoyaltyPointsException($locked->loyalty_points);
            }

            $entry = LoyaltyLedgerEntry::create([
                'organization_id' => $locked->organization_id,
                'patient_identity_id' => $locked->patient_identity_id,
                'appointment_id' => $appointmentId,
                'points' => $delta,
                'reason' => $reason,
                'note' => $note,
                'created_by_user_id' => $userId,
            ]);

            $locked->loyalty_points += $delta;
            $locked->save();
            $record->loyalty_points = $locked->loyalty_points;

            return $entry;
        });
    }
}
