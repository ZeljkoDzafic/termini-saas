<?php

declare(strict_types=1);

namespace App\Domain\Marketplace;

use App\Models\Location;
use App\Models\SponsoredCampaign;

/**
 * T505: sponzorisani rezultat MORA imati jasnu oznaku reklame (`disclosure_label`), nikad
 * zamaskiran kao organski rezultat (DIRECTORY-GEO.md "Ranking", DENTIST-PROFILES.md "Povjerenje
 * i ranking"). Ova klasa namjerno ne dodjeljuje sponzorisanju nikakav ranking bonus — pozicija u
 * rezultatima ostaje odredjena istim pravilima kao organski rezultat (vidi
 * App\Domain\Directory\Search\PracticeSearchService::relevanceScore(), koja ne zna za
 * sponzorstvo); ova klasa samo OZNACAVA vec prisutan rezultat, ne mijenja mu poziciju.
 */
final readonly class SponsoredPlacementService
{
    public function activeCampaignFor(Location $location): ?SponsoredCampaign
    {
        return SponsoredCampaign::withoutTenantScope()
            ->where('location_id', $location->id)
            ->where('active', true)
            ->whereRaw('period @> now()')
            ->orderByDesc('created_at')
            ->first();
    }

    /**
     * Nikad prazan string — DIRECTORY-GEO.md/schema.sql: `disclosure_label` ima DB default
     * 'Sponsored', ali ovaj servis eksplicitno garantuje da prezentacioni sloj uvijek dobije
     * citljivu oznaku cak i ako je kolona greskom postavljena na prazan string.
     */
    public function disclosureLabel(SponsoredCampaign $campaign): string
    {
        return trim($campaign->disclosure_label) !== '' ? $campaign->disclosure_label : 'Sponsored';
    }
}
