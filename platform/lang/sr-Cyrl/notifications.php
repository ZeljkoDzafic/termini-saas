<?php

declare(strict_types=1);

// Vidi lang/bs/notifications.php za pravila (skup kljuceva, sta ne smije u poruku).
return [
    'appointment_reminder' => 'Подсјетник: имате стоматолошки термин :time. Ако не можете доћи, молимо откажите на вријеме.',
    'appointment_reminder_with_practice' => 'Подсјетник: имате стоматолошки термин :time (:practice). Ако не можете доћи, молимо откажите на вријеме.',

    // Link za potvrdu/otkaz u podsjetniku (spec 002 PX-14)
    'appointment_respond' => 'Потврдите или откажите: :url',

    // Poziv na kontrolu (spec 002 PX-20): samo ordinacija i link na javni profil, bez klinickih podataka.
    'recall_invite' => 'Вријеме је за контролу у ординацији :practice. Закажите термин: :url',
    // Poslije posjete: zahvalnica i link za ocjenu (bez vrste zahvata, pravilo 7).
    'post_visit' => 'Хвала што сте били у ординацији :practice. Како је прошло? Оцјена за 10 секунди: :url',
];
