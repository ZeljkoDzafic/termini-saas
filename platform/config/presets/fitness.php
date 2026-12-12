<?php

// Personalni trener, joga, pilates: individualni termini. Grupni termini (kapacitet više od jedne osobe)
// jezgro ne podržava; stavka traži `group_sessions` i preskače se dok mogućnost ne postoji.
return [
    'key' => 'fitness',
    'version' => 1,
    'recommended_plan' => 'start',
    'terminology' => ['client' => 'client', 'resource' => 'studio'],
    'requires' => ['group_sessions'],
    'groups' => ['personal', 'mind_body', 'group'],
    'services' => [
        ['code' => 'intro_session', 'group' => 'personal', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 0]],
        ['code' => 'fitness_assessment', 'group' => 'personal', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 25]],
        ['code' => 'personal_30', 'group' => 'personal', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 20]],
        ['code' => 'personal_60', 'group' => 'personal', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 35]],
        ['code' => 'online_training', 'group' => 'personal', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 25]],
        ['code' => 'yoga_private', 'group' => 'mind_body', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 40]],
        ['code' => 'pilates_private', 'group' => 'mind_body', 'duration' => 55, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 40]],
        ['code' => 'group_class', 'group' => 'group', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 8], 'group_capacity' => 12, 'requires' => ['group_sessions']],
    ],
    'resources' => [
        ['code' => 'studio', 'type' => 'room', 'count' => 1, 'groups' => ['personal', 'mind_body', 'group']],
    ],
    'opening_hours' => [1 => ['07:00', '20:00'], 2 => ['07:00', '20:00'], 3 => ['07:00', '20:00'], 4 => ['07:00', '20:00'], 5 => ['07:00', '19:00'], 6 => ['09:00', '13:00']],
    'booking_rules' => ['min_notice_minutes' => 240, 'max_advance_days' => 30, 'max_bookings_per_day' => null, 'patient_self_cancel' => true, 'patient_cancel_notice_hours' => 12, 'patient_self_reschedule' => true],
    'packages' => [
        ['code' => 'personal_10', 'service' => 'personal_60', 'sessions' => 10, 'price' => 320, 'validity_days' => 90],
        ['code' => 'yoga_10', 'service' => 'yoga_private', 'sessions' => 10, 'price' => 360, 'validity_days' => 120],
    ],
    'vouchers' => [35, 70],
    'messages' => ['confirmation', 'reminder_24h', 'thanks_review', 'birthday', 'rebook_reminder'],
    'tags' => [
        ['code' => 'regular', 'color' => 'success'],
        ['code' => 'new_client', 'color' => 'info'],
        ['code' => 'package_active', 'color' => 'warning'],
    ],
    'forms' => [
        'intake' => [
            'fields' => [
                ['code' => 'goals', 'type' => 'longtext', 'required' => false],
                ['code' => 'experience', 'type' => 'text', 'required' => false],
                ['code' => 'preferred_contact', 'type' => 'text', 'required' => false],
            ],
        ],
    ],
    'checklist' => ['add_staff', 'set_hours', 'review_prices', 'publish_profile', 'test_booking', 'connect_reminders'],
];
