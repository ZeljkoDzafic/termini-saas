<?php

declare(strict_types=1);

/**
 * Rast i CRM funkcije (limiti rezervacija, QR/kratki linkovi, CRM, recenzije, prepiska, kalendar,
 * video-sastanci) — bosanski (latinica). Skup kljuceva je identican u svih 7 jezika (bs, hr, sr, sr-Cyrl, mk,
 * sl, en); tests/Feature/Public/GrowthLocaleParityTest.php poredi sve fajlove sa lang/bs/growth.php.
 * hr/sr/sl/mk prevodi su prvi nacrt i traze pregled izvornog govornika.
 */
return [
    'respond' => [
        'reschedule' => 'Pomjeri termin',
        'cancel_blocked' => 'Rok za samostalni otkaz je istekao. Za promjenu pozovite biznis.',
        'rescheduled' => 'Termin je pomjeren. Hvala!',
    ],
    'reschedule' => [
        'title' => 'Pomjeranje termina',
        'intro' => 'Izaberite novi termin. Osoblje i usluga ostaju isti.',
        'no_slots' => 'Trenutno nema slobodnih termina. Pozovite biznis.',
        'error_unavailable' => 'Taj termin više nije slobodan. Izaberite drugi.',
        'error_invalid' => 'Neispravan izbor termina.',
        'submit' => 'Potvrdi novi termin',
        'back' => 'Nazad',
    ],
    'rules' => [
        'section' => 'Limiti i samouslužna pravila',
        'max_bookings_per_day' => 'Najviše termina dnevno',
        'max_bookings_per_day_hint' => 'Prazno = bez limita. Važi za online zakazivanje; osoblje u panelu može upisati termin i preko limita.',
        'patient_self_cancel' => 'Klijent može sam otkazati iz linka',
        'patient_self_reschedule' => 'Klijent može sam pomjeriti termin',
        'patient_reschedule_notice_hours' => 'Rok za pomjeranje (sati prije termina)',
        'patient_max_reschedules' => 'Najviše pomjeranja po terminu',
        'service_min_notice_minutes' => 'Minimalna najava (min) za ovu uslugu',
        'service_max_advance_days' => 'Najviše dana unaprijed za ovu uslugu',
        'override_hint' => 'Prazno = pravilo lokacije.',
        'engagement_max_bookings_per_day' => 'Najviše termina dnevno za ovo osoblje',
    ],
    'links' => [
        'nav' => 'Linkovi i QR kodovi',
        'label' => 'link za zakazivanje',
        'fields' => [
            'label' => 'Naziv (npr. Izlog, Instagram)',
            'location' => 'Lokacija',
            'service' => 'Usluga',
            'all_services' => 'Sve usluge (izbor na stranici)',
            'short_url' => 'Kratki link',
            'utm_source' => 'UTM izvor (utm_source)',
            'utm_medium' => 'UTM medij (utm_medium)',
            'utm_campaign' => 'UTM kampanja (utm_campaign)',
            'clicks' => 'Klikovi',
            'bookings' => 'Rezervacije',
            'active' => 'Aktivan',
            'last_click' => 'Zadnji klik',
        ],
        'hints' => [
            'utm' => 'Slova, brojevi, tačka, crtica i razmak. Služi za praćenje izvora rezervacija.',
            'service' => 'Prazno = klijent bira uslugu na stranici.',
        ],
        'actions' => [
            'qr' => 'QR kod',
            'qr_download' => 'Preuzmi SVG',
            'qr_close' => 'Zatvori',
        ],
        'qr' => [
            'heading' => 'QR kod za zakazivanje',
            'hint' => 'Odštampajte za izlog ili recepciju. Klijent skenira i otvara zakazivanje; klik i rezervacija se broje uz ovaj link.',
        ],
        'saved' => 'Link je sačuvan.',
    ],
];
