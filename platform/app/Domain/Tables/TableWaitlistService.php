<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Domain\Clinical\Patient\PatientRegistrar;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\TableWaitlistEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lista cekanja za sto (spec 006, odluka D12): kad je za datum i broj gostiju sve puno, gost ostavlja kontakt i vremenski prozor.
 * Kad se sto oslobodi (otkaz, no-show), prvi po redu cije se potrebe mogu zadovoljiti dobija obavijest sa linkom na stranicu rezervacije;
 * rezervacija se NE pravi automatski (gost potvrdjuje sam, pa nema lazne obaveze ni depozita bez pristanka). Tenant kontekst obavezan.
 */
final class TableWaitlistService
{
    public function __construct(
        private readonly PatientRegistrar $registrar,
        private readonly TableAvailability $availability,
        private readonly TableReservationNotifier $notifier,
    ) {}

    /**
     * @throws TableRuleException
     */
    public function join(Location $location, GuestContact $guest, string $date, int $party, string $from, string $to): TableWaitlistEntry
    {
        $settings = TableConfig::settings($location);
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $location->timezone);

        if (! $location->table_booking_enabled || ! $settings->waitlist_enabled || $day === false
            || $party < 1 || $party > $settings->max_party_size
            || $day->endOfDay()->isPast() || $day->greaterThan(CarbonImmutable::now()->addDays($settings->max_advance_days))
            || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $from) !== 1 || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $to) !== 1 || $from > $to) {
            throw new TableRuleException(TableRuleException::DISABLED);
        }

        return DB::transaction(function () use ($location, $guest, $day, $party, $from, $to): TableWaitlistEntry {
            $identity = $this->registrar->registerGlobalIdentity([
                'legal_name' => $guest->name !== '' ? $guest->name : null,
                'contact' => $guest->phone !== '' ? $guest->phone : null,
            ]);
            $this->relate($location, $identity);

            return TableWaitlistEntry::create([
                'organization_id' => $location->organization_id,
                'location_id' => $location->id,
                'patient_identity_id' => $identity->id,
                'party_size' => $party,
                'desired_date' => $day->toDateString(),
                'from_time' => $from.':00',
                'to_time' => $to.':00',
                'status' => 'waiting',
                'guest_email_enc' => EncryptedBinary::encrypt($guest->email !== null && $guest->email !== '' ? mb_strtolower(trim($guest->email)) : null),
                'language' => in_array($guest->language, ['bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'], true) ? $guest->language : 'sr',
            ]);
        });
    }

    /**
     * Obavjestava prvog po redu cije se potrebe sada mogu zadovoljiti za dati lokalni datum; vraca obavijesteni unos ili null.
     */
    public function notifyFreed(Location $location, string $date): ?TableWaitlistEntry
    {
        $entries = TableWaitlistEntry::query()
            ->where('location_id', $location->id)
            ->where('desired_date', $date)
            ->where('status', 'waiting')
            ->orderBy('created_at')
            ->get();

        foreach ($entries as $entry) {
            $fits = false;

            foreach ($this->availability->slots($location, $date, $entry->party_size) as $slot) {
                $local = $slot->start->setTimezone($location->timezone)->format('H:i:s');
                $fits = $fits || ($local >= $entry->from_time && $local <= $entry->to_time);
            }

            if (! $fits) {
                continue;
            }

            $this->notifier->sendWaitlist($entry, $location);
            $entry->forceFill(['status' => 'notified', 'notified_at' => CarbonImmutable::now()])->save();

            return $entry;
        }

        return null;
    }

    /**
     * Unosi za protekle datume prelaze u `expired` (poziva dnevni zadatak).
     */
    public function expirePast(Location $location): int
    {
        $today = CarbonImmutable::now($location->timezone)->toDateString();

        return TableWaitlistEntry::query()
            ->where('location_id', $location->id)
            ->whereIn('status', ['waiting', 'notified'])
            ->where('desired_date', '<', $today)
            ->update(['status' => 'expired']);
    }

    private function relate(Location $location, PatientIdentity $identity): void
    {
        PracticeRelationship::query()->firstOrCreate(
            ['organization_id' => $location->organization_id, 'patient_identity_id' => $identity->id],
            ['status' => 'active', 'verification_method' => 'table_waitlist', 'verified_at' => null],
        );
        $this->registrar->registerAtOrganization($identity, $location->organization_id);
    }
}
