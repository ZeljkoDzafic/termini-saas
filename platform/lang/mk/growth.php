<?php

declare(strict_types=1);

/**
 * Rast i CRM funkcije (limiti rezervacija, QR/kratki linkovi, CRM, recenzije, prepiska, kalendar,
 * video-sastanci) — makedonski. Skup kljuceva je identican u svih 7 jezika (bs, hr, sr, sr-Cyrl, mk,
 * sl, en); tests/Feature/Public/GrowthLocaleParityTest.php poredi sve fajlove sa lang/bs/growth.php.
 * hr/sr/sl/mk prevodi su prvi nacrt i traze pregled izvornog govornika.
 */
return [
    'respond' => [
        'reschedule' => 'Измести термин',
        'cancel_blocked' => 'Рокот за самостојно откажување помина. За промена јавете се во бизнисот.',
        'rescheduled' => 'Терминот е изместен. Благодариме!',
    ],
    'reschedule' => [
        'title' => 'Поместување на термин',
        'intro' => 'Изберете нов термин. Персоналот и услугата остануваат исти.',
        'no_slots' => 'Моментално нема слободни термини. Јавете се во бизнисот.',
        'error_unavailable' => 'Тој термин веќе не е слободен. Изберете друг.',
        'error_invalid' => 'Неважечки избор на термин.',
        'submit' => 'Потврди нов термин',
        'back' => 'Назад',
    ],
    'rules' => [
        'section' => 'Лимити и правила за самопослужување',
        'max_bookings_per_day' => 'Најмногу термини дневно',
        'max_bookings_per_day_hint' => 'Празно = без лимит. Важи за онлајн закажување; персоналот во панелот може да внесе термин и над лимитот.',
        'patient_self_cancel' => 'Клиентот може сам да откаже од линкот',
        'patient_self_reschedule' => 'Клиентот може сам да го помести терминот',
        'patient_reschedule_notice_hours' => 'Рок за поместување (часови пред терминот)',
        'patient_max_reschedules' => 'Најмногу поместувања по термин',
        'service_min_notice_minutes' => 'Минимална најава (мин) за оваа услуга',
        'service_max_advance_days' => 'Најмногу денови однапред за оваа услуга',
        'override_hint' => 'Празно = важи правилото на локацијата.',
        'engagement_max_bookings_per_day' => 'Најмногу термини дневно за овој персонал',
    ],
];
