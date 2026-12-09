<?php

declare(strict_types=1);

/**
 * Rast i CRM funkcije (limiti rezervacija, QR/kratki linkovi, CRM, recenzije, prepiska, kalendar,
 * video-sastanci) — srpski (cirilica). Skup kljuceva je identican u svih 7 jezika (bs, hr, sr, sr-Cyrl, mk,
 * sl, en); tests/Feature/Public/GrowthLocaleParityTest.php poredi sve fajlove sa lang/bs/growth.php.
 * hr/sr/sl/mk prevodi su prvi nacrt i traze pregled izvornog govornika.
 */
return [
    'respond' => [
        'reschedule' => 'Помери термин',
        'cancel_blocked' => 'Рок за самостални отказ је истекао. За промену позовите бизнис.',
        'rescheduled' => 'Термин је померен. Хвала!',
    ],
    'reschedule' => [
        'title' => 'Померање термина',
        'intro' => 'Изаберите нови термин. Особље и услуга остају исти.',
        'no_slots' => 'Тренутно нема слободних термина. Позовите бизнис.',
        'error_unavailable' => 'Тај термин више није слободан. Изаберите други.',
        'error_invalid' => 'Неисправан избор термина.',
        'submit' => 'Потврди нови термин',
        'back' => 'Назад',
    ],
    'rules' => [
        'section' => 'Лимити и самоуслужна правила',
        'max_bookings_per_day' => 'Највише термина дневно',
        'max_bookings_per_day_hint' => 'Празно = без лимита. Важи за online заказивање; особље у панелу може уписати термин и преко лимита.',
        'patient_self_cancel' => 'Клијент може сам отказати из линка',
        'patient_self_reschedule' => 'Клијент може сам померити термин',
        'patient_reschedule_notice_hours' => 'Рок за померање (сати пре термина)',
        'patient_max_reschedules' => 'Највише померања по термину',
        'service_min_notice_minutes' => 'Минимална најава (мин) за ову услугу',
        'service_max_advance_days' => 'Највише дана унапред за ову услугу',
        'override_hint' => 'Празно = правило локације.',
        'engagement_max_bookings_per_day' => 'Највише термина дневно за ово особље',
    ],
];
