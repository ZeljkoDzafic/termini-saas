<?php

/*
| Public "How it works" page (/kako-radi). Copy lives in lang/<locale>/how_it_works.php.
| See docs/HOW-IT-WORKS.md for how to replace a screenshot or change the video.
|
| Video: one product video per language, hosted on Wistia (public hashed IDs, not secrets). `ids` is
| keyed by video language (sr, en, sl, mk); an empty map means "Video coming soon" (no iframe, no
| script, no CSP header). `locale_map` picks the video language for a site locale (bs, hr and sr-Cyrl
| use the sr video); a locale not in the map uses `fallback`. The poster is a local file
| public/brand/video/<product>-<language>-poster.jpg, so nothing is requested from Wistia before the
| click. `music` is the track title in the CC BY 4.0 credit shown under the player (lang key video_music).
*/

return [
    'video' => [
        'provider' => 'wistia',
        'product' => 'nadjitermin',
        'ids' => [
            'sr' => '70apta5t5s',
            'en' => '3jnzeij6zl',
            'sl' => 'zea6t7v6xb',
            'mk' => 'wcbpfup2kf',
        ],
        'locale_map' => [
            'sr' => 'sr', 'sr-Cyrl' => 'sr', 'bs' => 'sr', 'hr' => 'sr',
            'en' => 'en', 'sl' => 'sl', 'mk' => 'mk',
        ],
        'fallback' => 'en',
        'poster' => ['width' => 960, 'height' => 540],
        'music' => 'Wallpaper',
        // Optional link to a transcript or subtitles (any https URL or site path), shown next to the video.
        'transcript' => env('HOW_IT_WORKS_TRANSCRIPT'),
    ],

    // Screenshots: public/brand/how-it-works/<name>-<width>.webp (scripts/how-it-works-optimize.mjs).
    // `width`/`height` are of the LARGEST file; `widths` lists the generated files (default 1280 and 640).
    // A null entry is a step without a screenshot.
    'images' => [
        'client' => [
            ['name' => 'client-public-page', 'width' => 1280, 'height' => 1000],
            ['name' => 'client-booking', 'width' => 1280, 'height' => 640],
            ['name' => 'client-table', 'width' => 1280, 'height' => 1000],
        ],
        'business' => [
            ['name' => 'business-calendar', 'width' => 1280, 'height' => 1053],
            ['name' => 'business-floor', 'width' => 1280, 'height' => 900],
            ['name' => 'business-settings', 'width' => 1280, 'height' => 900],
        ],
    ],
];
