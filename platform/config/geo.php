<?php

/**
 * Geo module defaults (cities / countries of the former Yugoslavia). Copied to config/geo.php by scripts/port-geo.sh
 * so an app can override values; app/Support/Geo/GeoServiceProvider merges these as fallback.
 */
return [
    /*
     * How Kosovo i Metohija is presented. This is a political and business decision of the product owner, not a technical one.
     *   serbia   (default) KiM cities are part of Serbia (country RS, area "kim"); there is no separate country in the lists.
     *   separate           KiM cities are listed under a separate country "XK"; RS no longer contains them.
     * The data in the database never changes between modes.
     */
    'kosovo_mode' => env('GEO_KOSOVO_MODE', 'serbia'),

    /** Locales that should show Cyrillic names (name_cyr), compared case-insensitively with "_" and "-" treated alike. */
    'cyrillic_locales' => ['sr-cyrl', 'sr_cyrl', 'sr-cyr', 'mk'],

    /** Public endpoint /geo/cities and /geo/countries. */
    'route' => [
        'enabled' => true,
        'prefix' => 'geo',
        'middleware' => [],
        'rate_limit_per_minute' => (int) env('GEO_RATE_LIMIT', 60),
        'cache_seconds' => (int) env('GEO_CACHE_SECONDS', 60),
        'max_results' => 20,
    ],

    /** Path of the dataset consumed by `php artisan geo:seed` (copy of geo-data/data/geo.json). */
    'data_path' => env('GEO_DATA_PATH', database_path('data/geo/geo.json')),

    /** Default country in GeoCitySelect when none given. */
    'default_country' => env('GEO_DEFAULT_COUNTRY', 'BA'),

    /**
     * Fiscal jurisdiction used for Brcko District. [PROVJERA] Brcko has its own tax administration; which fiscalization
     * regime applies is not confirmed, so the default is null (fail closed). Set to 'ba-fbih' or 'ba-srp' only after
     * the business/legal decision.
     */
    'brcko_fiscal_jurisdiction' => env('GEO_BRCKO_FISCAL_JURISDICTION'),
];
