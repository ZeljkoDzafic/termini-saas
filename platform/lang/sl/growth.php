<?php

declare(strict_types=1);

/**
 * Rast i CRM funkcije (limiti rezervacija, QR/kratki linkovi, CRM, recenzije, prepiska, kalendar,
 * video-sastanci) — slovenski. Skup kljuceva je identican u svih 7 jezika (bs, hr, sr, sr-Cyrl, mk,
 * sl, en); tests/Feature/Public/GrowthLocaleParityTest.php poredi sve fajlove sa lang/bs/growth.php.
 * hr/sr/sl/mk prevodi su prvi nacrt i traze pregled izvornog govornika.
 */
return [
    'respond' => [
        'reschedule' => 'Prestavi termin',
        'cancel_blocked' => 'Rok za samostojno odpoved je potekel. Za spremembo pokličite podjetje.',
        'rescheduled' => 'Termin je prestavljen. Hvala!',
    ],
    'reschedule' => [
        'title' => 'Prestavitev termina',
        'intro' => 'Izberite nov termin. Osebje in storitev ostaneta enaka.',
        'no_slots' => 'Trenutno ni prostih terminov. Pokličite podjetje.',
        'error_unavailable' => 'Ta termin ni več prost. Izberite drugega.',
        'error_invalid' => 'Neveljavna izbira termina.',
        'submit' => 'Potrdi nov termin',
        'back' => 'Nazaj',
    ],
    'rules' => [
        'section' => 'Omejitve in pravila samopostrežbe',
        'max_bookings_per_day' => 'Največ terminov na dan',
        'max_bookings_per_day_hint' => 'Prazno = brez omejitve. Velja za spletno rezervacijo; osebje v pultu lahko doda termin tudi čez omejitev.',
        'patient_self_cancel' => 'Stranka lahko sama odpove s povezave',
        'patient_self_reschedule' => 'Stranka lahko sama prestavi termin',
        'patient_reschedule_notice_hours' => 'Rok za prestavitev (ur pred terminom)',
        'patient_max_reschedules' => 'Največ prestavitev na termin',
        'service_min_notice_minutes' => 'Minimalni predhodni čas (min) za to storitev',
        'service_max_advance_days' => 'Največ dni vnaprej za to storitev',
        'override_hint' => 'Prazno = velja pravilo lokacije.',
        'engagement_max_bookings_per_day' => 'Največ terminov na dan za to osebje',
    ],
    'links' => [
        'nav' => 'Povezave in QR kode',
        'label' => 'povezava za rezervacije',
        'fields' => [
            'label' => 'Ime (npr. izložba, Instagram)',
            'location' => 'Lokacija',
            'service' => 'Storitev',
            'all_services' => 'Vse storitve (izbira na strani)',
            'short_url' => 'Kratka povezava',
            'utm_source' => 'UTM vir (utm_source)',
            'utm_medium' => 'UTM medij (utm_medium)',
            'utm_campaign' => 'UTM kampanja (utm_campaign)',
            'clicks' => 'Kliki',
            'bookings' => 'Rezervacije',
            'active' => 'Aktivna',
            'last_click' => 'Zadnji klik',
        ],
        'hints' => [
            'utm' => 'Črke, številke, pika, vezaj in presledek. Služi za spremljanje vira rezervacij.',
            'service' => 'Prazno = stranka izbere storitev na strani.',
        ],
        'actions' => [
            'qr' => 'QR koda',
            'qr_download' => 'Prenesi SVG',
            'qr_close' => 'Zapri',
        ],
        'qr' => [
            'heading' => 'QR koda za rezervacije',
            'hint' => 'Natisnite za izložbo ali recepcijo. Stranka skenira in odpre rezervacijo; kliki in rezervacije se štejejo pri tej povezavi.',
        ],
        'saved' => 'Povezava je shranjena.',
    ],
];
