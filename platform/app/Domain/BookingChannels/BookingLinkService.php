<?php

declare(strict_types=1);

namespace App\Domain\BookingChannels;

use App\Models\BookingLink;
use App\Models\Location;
use App\Models\Service;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Kratki linkovi za online zakazivanje (po lokaciji i opciono po usluzi) sa UTM oznakama.
 * Kod je slucajan (8 znakova a-z0-9), jedinstven na nivou platforme jer je /r/{code} javan i bez
 * tenant konteksta; ne otkriva ni biznis ni lokaciju.
 */
final class BookingLinkService
{
    public function __construct(private readonly TenantContext $tenant, private readonly AuditLogger $audit) {}

    /**
     * @param  array{source?: ?string, medium?: ?string, campaign?: ?string}  $utm
     */
    public function create(Location $location, ?Service $service, string $label, array $utm = [], ?string $userId = null): BookingLink
    {
        $organizationId = $this->tenant->id() ?? $location->organization_id;

        if ($location->organization_id !== $organizationId || ($service instanceof Service && $service->organization_id !== $organizationId)) {
            throw new InvalidArgumentException('Lokacija i usluga moraju pripadati istom biznisu.');
        }

        $link = BookingLink::create([
            'organization_id' => $organizationId,
            'location_id' => $location->id,
            'service_id' => $service?->id,
            'code' => $this->uniqueCode(),
            'label' => $label,
            'utm_source' => BookingAttribution::clean($utm['source'] ?? null),
            'utm_medium' => BookingAttribution::clean($utm['medium'] ?? null),
            'utm_campaign' => BookingAttribution::clean($utm['campaign'] ?? null),
            'active' => true,
            'created_by_user_id' => $userId,
        ]);

        $this->audit->record(new AuditEvent(
            action: 'booking_link.created',
            resourceType: 'booking_links',
            resourceId: $link->id,
            patientIdentityId: null,
            purpose: 'marketing',
            consentGrantId: null,
            result: 'success',
            context: ['location_id' => $location->id, 'service_id' => $service?->id],
            actorUserId: $userId,
            actingOrganizationId: $organizationId,
        ));

        return $link;
    }

    /** Kratki link koji se stampa/dijeli (isti kod daje i QR). */
    public static function shortUrl(BookingLink $link): string
    {
        return route('booking-link.go', ['code' => $link->code]);
    }

    /**
     * Odredisna stranica zakazivanja sa UTM oznakama linka i kodom (da rezervacija zna izvor).
     */
    public static function targetUrl(BookingLink $link, Location $location): ?string
    {
        if ($location->public_slug === null || $location->public_slug === '') {
            return null;
        }

        $attribution = new BookingAttribution($link->code, array_filter([
            'source' => $link->utm_source,
            'medium' => $link->utm_medium,
            'campaign' => $link->utm_campaign,
        ], fn (?string $v): bool => $v !== null));

        $query = $attribution->toQuery();

        if ($link->service_id !== null) {
            $query = ['usluga' => $link->service_id] + $query;
        }

        return route('public.book', ['slug' => $location->public_slug] + $query);
    }

    private function uniqueCode(): string
    {
        do {
            $code = Str::lower(Str::random(8));
        } while (preg_match('/^[a-z0-9]{8}$/', $code) !== 1 || BookingLink::withoutTenantScope()->where('code', $code)->exists());

        return $code;
    }
}
