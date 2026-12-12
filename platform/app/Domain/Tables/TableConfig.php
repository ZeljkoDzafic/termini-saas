<?php

declare(strict_types=1);

namespace App\Domain\Tables;

use App\Models\Location;
use App\Models\TableDwellRule;
use App\Models\TableSetting;

/**
 * Citanje konfiguracije rezervacije stolova lokacije (u tenant kontekstu): podesavanja sa zadanim vrijednostima kad red ne postoji
 * i trajanje boravka po velicini drustva.
 */
final class TableConfig
{
    public const array OCCASIONS = ['birthday', 'anniversary', 'business', 'date', 'other'];

    /** @var array<string, mixed> */
    public const array DEFAULTS = [
        'slot_interval_min' => 15,
        'buffer_min' => 10,
        'default_dwell_min' => 90,
        'max_party_size' => 10,
        'min_notice_minutes' => 60,
        'max_advance_days' => 60,
        'combine_tables' => true,
        'max_combined_tables' => 3,
        'overbooking_enabled' => false,
        'overbooking_percent' => 10,
        'auto_confirm' => true,
        'waitlist_enabled' => true,
        'deposit_enabled' => false,
        'deposit_per_person' => null,
        'deposit_min_party' => 6,
        'no_show_grace_minutes' => 15,
        'guest_matching_enabled' => false,
    ];

    /**
     * Podesavanja lokacije; kad red ne postoji, vraca nesacuvan model sa zadanim vrijednostima baze.
     */
    public static function settings(Location $location): TableSetting
    {
        $found = TableSetting::query()->find($location->id);

        if ($found instanceof TableSetting) {
            return $found;
        }

        return new TableSetting([
            'location_id' => $location->id,
            'organization_id' => $location->organization_id,
            ...self::DEFAULTS,
        ]);
    }

    /**
     * Trajanje boravka u minutama za drustvo: pravilo koje pokriva velicinu, inace zadano trajanje lokacije.
     */
    public static function dwellMinutes(Location $location, TableSetting $settings, int $party): int
    {
        $rule = TableDwellRule::query()
            ->where('location_id', $location->id)
            ->where('party_min', '<=', $party)
            ->where('party_max', '>=', $party)
            ->first();

        return $rule instanceof TableDwellRule ? $rule->duration_min : $settings->default_dwell_min;
    }
}
