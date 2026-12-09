<?php

declare(strict_types=1);

// See lang/bs/notifications.php for the rules (key set, what must never go into a message).
return [
    'appointment_reminder' => 'Reminder: you have a dental appointment on :time. If you cannot make it, please cancel in advance.',
    'appointment_reminder_with_practice' => 'Reminder: you have a dental appointment on :time (:practice). If you cannot make it, please cancel in advance.',

    // Link za potvrdu/otkaz u podsjetniku (spec 002 PX-14)
    'appointment_respond' => 'Confirm or cancel: :url',

    // Poziv na kontrolu (spec 002 PX-20): samo biznis i link na javni profil, bez klinickih podataka.
    'recall_invite' => 'Time for your next visit at :practice. Book here: :url',
    // Poslije posjete: zahvalnica i link za ocjenu (bez vrste zahvata, pravilo 7).
    'post_visit' => 'Thanks for visiting :practice. How was it? Rate it in 10 seconds: :url',
];
