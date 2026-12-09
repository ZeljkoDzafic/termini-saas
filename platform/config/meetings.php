<?php

declare(strict_types=1);

return [

    /*
     * Osnovni URL Jitsi servera za automatski generisane sobe (usluge sa provajderom `jitsi` bez
     * stalnog linka). Javni meet.jit.si je podrazumijevani; biznis sa vlastitim serverom ga mijenja.
     * Nikakvi kredencijali nisu potrebni.
     */
    'jitsi_base_url' => env('MEETINGS_JITSI_BASE_URL', 'https://meet.jit.si'),
];
