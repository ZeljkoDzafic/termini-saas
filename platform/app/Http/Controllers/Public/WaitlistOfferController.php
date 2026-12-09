<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Notifications\NotificationConfig;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Domain\Scheduling\WaitlistOfferExpiredException;
use App\Domain\Scheduling\WaitlistOfferService;
use App\Enums\WaitlistStatus;
use App\Models\Location;
use App\Models\Organization;
use App\Models\WaitlistEntry;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Ponuda oslobodjenog termina sa liste cekanja: stranica iza potpisanog linka (organizacija +
 * ulazak, rok = kraj ponude), bez prijave. Ne prikazuje ime klijenta ni uslugu (isto kao link iz
 * podsjetnika); pokazuje vrijeme, biznis i dugmad "Prihvatam" / "Ne treba mi".
 */
final class WaitlistOfferController
{
    public function __construct(
        private readonly WaitlistOfferService $offers,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    public function show(string $organization, string $entry): View
    {
        return $this->within($organization, $entry, function (WaitlistEntry $e, Organization $o): View {
            $location = $e->location_id !== null ? Location::query()->find($e->location_id) : null;
            $tz = $location instanceof Location ? $location->timezone : NotificationConfig::string('app.timezone', 'UTC');

            return view('public.waitlist-offer', [
                'organization' => $o,
                'location' => $location,
                'start' => $e->offered_slot?->start?->setTimezone($tz),
                'deadline' => $e->offer_expires_at?->setTimezone($tz),
                'active' => $e->status === WaitlistStatus::Offered && $e->offer_expires_at?->isFuture() === true,
                'state' => session('waitlist_state'),
                'entryId' => $e->id,
            ]);
        });
    }

    public function accept(string $organization, string $entry): RedirectResponse
    {
        $state = $this->within($organization, $entry, function (WaitlistEntry $e): string {
            try {
                $this->offers->accept($e);

                return 'accepted';
            } catch (WaitlistOfferExpiredException|SlotNoLongerAvailableException) {
                return 'unavailable';
            }
        });

        return back()->with('waitlist_state', $state);
    }

    public function decline(string $organization, string $entry): RedirectResponse
    {
        $this->within($organization, $entry, function (WaitlistEntry $e): void {
            $this->offers->decline($e);
        });

        return back()->with('waitlist_state', 'declined');
    }

    /**
     * @template T
     *
     * @param  Closure(WaitlistEntry, Organization): T  $callback
     * @return T
     */
    private function within(string $organizationId, string $entryId, Closure $callback): mixed
    {
        $organization = Organization::query()->whereKey($organizationId)->firstOrFail();

        return DB::transaction(function () use ($organization, $entryId, $callback): mixed {
            $this->variable->set($organization->id);

            return $this->tenant->runFor($organization->id, function () use ($organization, $entryId, $callback): mixed {
                $entry = WaitlistEntry::query()->whereKey($entryId)->firstOrFail();

                return $callback($entry, $organization);
            });
        });
    }
}
