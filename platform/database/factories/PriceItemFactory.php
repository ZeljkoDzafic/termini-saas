<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PriceType;
use App\Models\Organization;
use App\Models\PriceItem;
use Illuminate\Support\Str;

/**
 * T1206: ovaj repo (provjereno `database/factories/*.php` prije pisanja ovog fajla) nema NIJEDNU
 * postojecu Laravel Eloquent factory niti `HasFactory` trait ni na jednom modelu — dominantan
 * obrazac za sintetske testne podatke je rucna konstrukcija preko `Model::create()` (vidi
 * `tests/Feature/Availability/Support/BookingFixtures.php`). `app/Models/**` je van dosega ovog
 * taska, pa dodavanje `HasFactory` trait-a modelu nije opcija. Ova klasa daje isti "sintetski
 * podaci" ugovor (AGENTS.md pravilo 10) kroz obican staticki builder umjesto `Model::factory()`,
 * bez uvodjenja Eloquent factory mehanizma koji repo inace ne koristi nigdje drugo.
 */
final class PriceItemFactory
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function new(Organization $organization, array $overrides = []): PriceItem
    {
        return PriceItem::create([
            'organization_id' => $organization->id,
            'name' => 'Usluga '.Str::random(6),
            'price_type' => PriceType::Fixed,
            'amount_min' => '50.00',
            'amount_max' => null,
            'currency' => 'BAM',
            'active' => true,
            ...$overrides,
        ]);
    }
}
