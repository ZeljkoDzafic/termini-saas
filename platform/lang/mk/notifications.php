<?php

declare(strict_types=1);

// Vidi lang/bs/notifications.php za pravila (skup kljuceva, sta ne smije u poruku).
return [
    'appointment_reminder' => 'Потсетник: имате стоматолошки термин :time. Ако не можете да дојдете, ве молиме откажете навреме.',
    'appointment_reminder_with_practice' => 'Потсетник: имате стоматолошки термин :time (:practice). Ако не можете да дојдете, ве молиме откажете навреме.',

    // Link za potvrdu/otkaz u podsjetniku (spec 002 PX-14)
    'appointment_respond' => 'Потврдете или откажете: :url',

    // Poziv na kontrolu (spec 002 PX-20): samo ordinacija i link na javni profil, bez klinickih podataka.
    'recall_invite' => 'Време е за контрола во ординацијата :practice. Закажете термин: :url',
    // Poslije posjete: zahvalnica i link za ocjenu (bez vrste zahvata, pravilo 7).
    'post_visit' => 'Ви благодариме што бевте во ординацијата :practice. Како помина? Оценка за 10 секунди: :url',
];
