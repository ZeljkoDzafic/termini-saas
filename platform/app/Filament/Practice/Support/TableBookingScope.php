<?php

declare(strict_types=1);

namespace App\Filament\Practice\Support;

use App\Models\Location;
use App\Models\Organization;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;

/**
 * Da li se stranice rezervacije stolova (spec 006) nude u meniju: biznis ima bar jednu lokaciju sa ukljucenom rezervacijom stola ili je
 * djelatnost `restaurant` (preset). Samo prikaz menija; pristup stranici provjeravaju canAccess() i politike.
 */
final class TableBookingScope
{
    public static function enabled(): bool
    {
        if (Location::query()->where('table_booking_enabled', true)->exists()) {
            return true;
        }

        $org = app(TenantContext::class)->id();
        $keys = $org !== null ? Organization::query()->whereKey($org)->value('activity_keys') : null;

        return is_string($keys) ? str_contains($keys, 'restaurant') : (is_array($keys) && in_array('restaurant', $keys, true));
    }

    public static function user(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    /**
     * Lokacije biznisa sa ukljucenom rezervacijom stola (za izbor lokacije u stranicama osoblja).
     *
     * @return array<string, string>
     */
    public static function locations(): array
    {
        $out = [];

        foreach (Location::query()->where('table_booking_enabled', true)->orderBy('name')->get(['id', 'name']) as $location) {
            $out[(string) $location->id] = $location->name;
        }

        return $out;
    }
}
