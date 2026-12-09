<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\ClientTagAssignment;
use App\Models\OrganizationPatientRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Segmentacija klijenata po pravilima (tenant-scoped kartoni). Podrzani kljucevi pravila, svi
 * opcioni i vezani logickim I:
 *
 *   tags_any: list<uuid>        ima BAR JEDNU od oznaka
 *   tags_all: list<uuid>        ima SVE oznake
 *   min_visits / max_visits: int
 *   inactive_days: int          zadnja posjeta prije vise od N dana (ili nikad posjetio)
 *   active_within_days: int     posjetio u zadnjih N dana
 *   min_no_shows: int
 *   min_loyalty_points: int
 *   birthday_month: 1-12        rodjendan u mjesecu (datum rodjenja je sifrovan -> filtrira se u PHP-u)
 *   marketing_only: bool        samo klijenti sa pristankom za marketing poruke
 *
 * Masovne poruke i cestitke UVIJEK koriste marketing_only (opt-in).
 */
final class ClientSegmentResolver
{
    /**
     * @param  array<string, mixed>  $rules
     * @return Builder<OrganizationPatientRecord>
     */
    public function query(array $rules): Builder
    {
        $query = OrganizationPatientRecord::query()->where('status', 'active');

        $anyTags = $this->ids($rules['tags_any'] ?? null);

        if ($anyTags !== []) {
            $query->whereIn('patient_identity_id', ClientTagAssignment::query()->whereIn('tag_id', $anyTags)->select('patient_identity_id'));
        }

        foreach ($this->ids($rules['tags_all'] ?? null) as $tagId) {
            $query->whereIn('patient_identity_id', ClientTagAssignment::query()->where('tag_id', $tagId)->select('patient_identity_id'));
        }

        if (isset($rules['min_visits']) && is_numeric($rules['min_visits'])) {
            $query->where('visit_count', '>=', (int) $rules['min_visits']);
        }

        if (isset($rules['max_visits']) && is_numeric($rules['max_visits'])) {
            $query->where('visit_count', '<=', (int) $rules['max_visits']);
        }

        if (isset($rules['inactive_days']) && is_numeric($rules['inactive_days'])) {
            $cutoff = CarbonImmutable::now()->subDays((int) $rules['inactive_days']);
            $query->where(fn (Builder $q): Builder => $q->whereNull('last_visit_at')->orWhere('last_visit_at', '<', $cutoff));
        }

        if (isset($rules['active_within_days']) && is_numeric($rules['active_within_days'])) {
            $query->where('last_visit_at', '>=', CarbonImmutable::now()->subDays((int) $rules['active_within_days']));
        }

        if (isset($rules['min_no_shows']) && is_numeric($rules['min_no_shows'])) {
            $query->where('no_show_count', '>=', (int) $rules['min_no_shows']);
        }

        if (isset($rules['min_loyalty_points']) && is_numeric($rules['min_loyalty_points'])) {
            $query->where('loyalty_points', '>=', (int) $rules['min_loyalty_points']);
        }

        if (($rules['marketing_only'] ?? false) === true) {
            $query->where('marketing_opt_in', true);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return Collection<int, OrganizationPatientRecord>
     */
    public function resolve(array $rules): Collection
    {
        $records = $this->query($rules)->with('patientIdentity')->get();
        $month = isset($rules['birthday_month']) && is_numeric($rules['birthday_month']) ? (int) $rules['birthday_month'] : null;

        if ($month === null) {
            return $records;
        }

        return $records->filter(fn (OrganizationPatientRecord $r): bool => self::birthMonth($r) === $month)->values();
    }

    public static function birthMonth(OrganizationPatientRecord $record): ?int
    {
        $dob = EncryptedBinary::decrypt($record->patientIdentity?->date_of_birth_enc);

        return $dob !== null && preg_match('/^\d{4}-(\d{2})-\d{2}/', $dob, $m) === 1 ? (int) $m[1] : null;
    }

    /**
     * @return list<string>
     */
    private function ids(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, fn (mixed $v): bool => is_string($v) && preg_match('/^[0-9a-f-]{36}$/i', $v) === 1));
    }
}
