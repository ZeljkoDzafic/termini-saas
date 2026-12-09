<?php

declare(strict_types=1);

namespace App\Domain\BookingChannels;

use App\Models\BookingLink;
use App\Models\Location;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Anoniman posjetilac poznaje samo kod. Citanje reda ide kroz RLS politiku `code_lookup` (sesijski
 * parametar termini.booking_link_code), a brojac klikova se azurira tek pod tenant kontekstom
 * nadjenog reda — nijedan drugi red booking_links nije vidljiv bez poznatog koda.
 */
final class BookingLinkResolver
{
    public function __construct(private readonly SetsPostgresTenantVariable $variable, private readonly TenantContext $tenant) {}

    /**
     * Aktivan link i njegova javno vidljiva lokacija, ili null. Pri uspjehu belezi klik.
     *
     * @return array{link: BookingLink, location: Location}|null
     */
    public function resolveAndRecordClick(string $code): ?array
    {
        if (preg_match('/^[a-z0-9]{6,12}$/', $code) !== 1) {
            return null;
        }

        return DB::transaction(function () use ($code): ?array {
            DB::statement('SELECT set_config(?, ?, true)', ['termini.booking_link_code', $code]);
            $link = BookingLink::withoutTenantScope()->where('code', $code)->where('active', true)->first();

            if (! $link instanceof BookingLink) {
                return null;
            }

            $this->variable->set($link->organization_id);

            return $this->tenant->runFor($link->organization_id, function () use ($link): ?array {
                $location = Location::query()->whereKey($link->location_id)->where('public_listed', true)->where('active', true)->first();

                if (! $location instanceof Location) {
                    return null;
                }

                BookingLink::query()->whereKey($link->id)->update([
                    'click_count' => DB::raw('click_count + 1'),
                    'last_clicked_at' => now(),
                ]);

                return ['link' => $link, 'location' => $location];
            });
        });
    }

    /**
     * Id linka za rezervaciju (kod iz URL-a -> red iste lokacije, pod vec postavljenim tenant
     * kontekstom). Nepoznat kod ili kod tudje lokacije se ignorise.
     */
    public function linkIdForBooking(?string $code, Location $location): ?string
    {
        if ($code === null) {
            return null;
        }

        $link = BookingLink::query()->where('code', $code)->where('location_id', $location->id)->first();

        return $link?->id;
    }
}
