<?php

declare(strict_types=1);

/**
 * Rast i CRM funkcije (limiti rezervacija, QR/kratki linkovi, CRM, recenzije, prepiska, kalendar,
 * video-sastanci) — English. Skup kljuceva je identican u svih 7 jezika (bs, hr, sr, sr-Cyrl, mk,
 * sl, en); tests/Feature/Public/GrowthLocaleParityTest.php poredi sve fajlove sa lang/bs/growth.php.
 * hr/sr/sl/mk prevodi su prvi nacrt i traze pregled izvornog govornika.
 */
return [
    'respond' => [
        'reschedule' => 'Reschedule appointment',
        'cancel_blocked' => 'The self-service cancellation deadline has passed. Please call the business to make changes.',
        'rescheduled' => 'Your appointment has been moved. Thank you!',
    ],
    'reschedule' => [
        'title' => 'Reschedule your appointment',
        'intro' => 'Choose a new time. The staff member and service stay the same.',
        'no_slots' => 'There are no free times right now. Please call the business.',
        'error_unavailable' => 'That time is no longer available. Please choose another.',
        'error_invalid' => 'Invalid selection.',
        'submit' => 'Confirm new time',
        'back' => 'Back',
    ],
    'rules' => [
        'section' => 'Limits and self-service rules',
        'max_bookings_per_day' => 'Maximum bookings per day',
        'max_bookings_per_day_hint' => 'Empty = no limit. Applies to online booking; staff in the panel can still add a booking above the limit.',
        'patient_self_cancel' => 'Client can cancel from the link',
        'patient_self_reschedule' => 'Client can reschedule on their own',
        'patient_reschedule_notice_hours' => 'Reschedule deadline (hours before)',
        'patient_max_reschedules' => 'Maximum reschedules per appointment',
        'service_min_notice_minutes' => 'Minimum notice (min) for this service',
        'service_max_advance_days' => 'Maximum days ahead for this service',
        'override_hint' => 'Empty = location rule applies.',
        'engagement_max_bookings_per_day' => 'Maximum bookings per day for this staff member',
    ],
    'links' => [
        'nav' => 'Links and QR codes',
        'label' => 'booking link',
        'fields' => [
            'label' => 'Name (e.g. Shop window, Instagram)',
            'location' => 'Location',
            'service' => 'Service',
            'all_services' => 'All services (chosen on the page)',
            'short_url' => 'Short link',
            'utm_source' => 'UTM source (utm_source)',
            'utm_medium' => 'UTM medium (utm_medium)',
            'utm_campaign' => 'UTM campaign (utm_campaign)',
            'clicks' => 'Clicks',
            'bookings' => 'Bookings',
            'active' => 'Active',
            'last_click' => 'Last click',
        ],
        'hints' => [
            'utm' => 'Letters, digits, dot, dash and space. Used to track where bookings come from.',
            'service' => 'Empty = the client picks the service on the page.',
        ],
        'actions' => [
            'qr' => 'QR code',
            'qr_download' => 'Download SVG',
            'qr_close' => 'Close',
        ],
        'qr' => [
            'heading' => 'Booking QR code',
            'hint' => 'Print it for the shop window or reception. Clients scan it to open booking; clicks and bookings are counted for this link.',
        ],
        'saved' => 'Link saved.',
    ],
];
