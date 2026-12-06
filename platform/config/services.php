<?php

declare(strict_types=1);

return [

    // Spec 002 PX-22: AI pomoc iz uputstava u panelu. Model dobija samo pitanje i uputstva, bez
    // podataka ordinacije ili pacijenata. Prazan kljuc = stranica nudi samo pretragu uputstava.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY', ''),
        'help_model' => env('ANTHROPIC_HELP_MODEL', 'claude-haiku-5-5'),
    ],

    /*
     * Antivirus za otpremljene dokumente (App\Jobs\ScanDocument). Dok je iskljucen, dokumenti
     * osim fotografija koje server sam ponovo kodira ostaju `pending` i ne isporucuju se.
     */
    'clamav' => [
        'enabled' => (bool) env('CLAMAV_ENABLED', false),
        'host' => env('CLAMAV_HOST', 'clamav'),
        'port' => (int) env('CLAMAV_PORT', 3310),
        'timeout' => (int) env('CLAMAV_TIMEOUT', 30),
    ],
];
