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
    'links' => [
        'nav' => 'Линкови и QR кодови',
        'label' => 'линк за закажување',
        'fields' => [
            'label' => 'Назив (на пр. излог, Инстаграм)',
            'location' => 'Локација',
            'service' => 'Услуга',
            'all_services' => 'Сите услуги (избор на страната)',
            'short_url' => 'Кус линк',
            'utm_source' => 'UTM извор (utm_source)',
            'utm_medium' => 'UTM медиум (utm_medium)',
            'utm_campaign' => 'UTM кампања (utm_campaign)',
            'clicks' => 'Кликови',
            'bookings' => 'Резервации',
            'active' => 'Активен',
            'last_click' => 'Последен клик',
        ],
        'hints' => [
            'utm' => 'Букви, бројки, точка, цртичка и празно место. Служи за следење на изворот на резервациите.',
            'service' => 'Празно = клиентот ја избира услугата на страната.',
        ],
        'actions' => [
            'qr' => 'QR код',
            'qr_download' => 'Преземи SVG',
            'qr_close' => 'Затвори',
        ],
        'qr' => [
            'heading' => 'QR код за закажување',
            'hint' => 'Отпечатете за излог или рецепција. Клиентот скенира и го отвора закажувањето; кликовите и резервациите се бројат за овој линк.',
        ],
        'saved' => 'Линкот е зачуван.',
    ],
];
