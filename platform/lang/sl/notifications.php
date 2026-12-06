<?php

declare(strict_types=1);

// Vidi lang/bs/notifications.php za pravila (skup kljuceva, sta ne smije u poruku).
return [
    'appointment_reminder' => 'Opomnik: imate zobozdravstveni termin :time. Če ne morete priti, vas prosimo, da termin pravočasno odpoveste.',
    'appointment_reminder_with_practice' => 'Opomnik: imate zobozdravstveni termin :time (:practice). Če ne morete priti, vas prosimo, da termin pravočasno odpoveste.',

    // Link za potvrdu/otkaz u podsjetniku (spec 002 PX-14)
    'appointment_respond' => 'Potrdite ali odpovejte: :url',

    // Poziv na kontrolu (spec 002 PX-20): samo ordinacija i link na javni profil, bez klinickih podataka.
    'recall_invite' => 'Čas je za kontrolni pregled v ordinaciji :practice. Rezervirajte termin: :url',
    // Poslije posjete: zahvalnica i link za ocjenu (bez vrste zahvata, pravilo 7).
    'post_visit' => 'Hvala za obisk v ordinaciji :practice. Kako je bilo? Ocena v 10 sekundah: :url',
];
