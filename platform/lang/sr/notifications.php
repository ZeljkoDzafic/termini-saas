<?php

declare(strict_types=1);

// Vidi lang/bs/notifications.php za pravila (skup kljuceva, sta ne smije u poruku).
return [
    'appointment_reminder' => 'Podsjetnik: imate stomatološki termin :time. Ako ne možete doći, molimo otkažite na vrijeme.',
    'appointment_reminder_with_practice' => 'Podsjetnik: imate stomatološki termin :time (:practice). Ako ne možete doći, molimo otkažite na vrijeme.',

    // Link za potvrdu/otkaz u podsjetniku (spec 002 PX-14)
    'appointment_respond' => 'Potvrdite ili otkažite: :url',

    // Poziv na kontrolu (spec 002 PX-20): samo ordinacija i link na javni profil, bez klinickih podataka.
    'recall_invite' => 'Vrijeme je za kontrolu u ordinaciji :practice. Zakažite termin: :url',
    // Poslije posjete: zahvalnica i link za ocjenu (bez vrste zahvata, pravilo 7).
    'post_visit' => 'Hvala što ste bili u ordinaciji :practice. Kako je prošlo? Ocjena za 10 sekundi: :url',
];
