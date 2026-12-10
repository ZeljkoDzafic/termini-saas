<?php

// Nokti: manikir, pedikir, gel lak, nadogradnja, skidanje, nail art. Dugi termini i buffer za čišćenje.
return [
    'key' => 'nails',
    'version' => 1,
    'recommended_plan' => 'start',
    'terminology' => ['client' => 'client', 'resource' => 'table'],
    'requires' => [],
    'groups' => ['hands', 'feet', 'extensions'],
    'services' => [
        ['code' => 'manicure', 'group' => 'hands', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 18]],
        ['code' => 'gel_polish_hands', 'group' => 'hands', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 28]],
        ['code' => 'gel_removal', 'group' => 'hands', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 10]],
        ['code' => 'nail_repair', 'group' => 'hands', 'duration' => 15, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 5]],
        ['code' => 'extension_new', 'group' => 'extensions', 'duration' => 120, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['range', 50, 80]],
        ['code' => 'extension_refill', 'group' => 'extensions', 'duration' => 90, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['range', 35, 55]],
        ['code' => 'nail_art', 'group' => 'extensions', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['range', 10, 30]],
        ['code' => 'pedicure', 'group' => 'feet', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['fixed', 25]],
        ['code' => 'pedicure_gel', 'group' => 'feet', 'duration' => 75, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['fixed', 35]],
    ],
    'resources' => [
        ['code' => 'nail_table', 'type' => 'chair', 'count' => 3, 'capabilities' => ['gel_lamp'], 'groups' => ['hands', 'extensions']],
        ['code' => 'pedicure_chair', 'type' => 'chair', 'count' => 1, 'groups' => ['feet']],
    ],
    'opening_hours' => [1 => ['09:00', '19:00'], 2 => ['09:00', '19:00'], 3 => ['09:00', '19:00'], 4 => ['09:00', '19:00'], 5 => ['09:00', '19:00'], 6 => ['09:00', '15:00']],
    'booking_rules' => ['min_notice_minutes' => 180, 'max_advance_days' => 45, 'max_bookings_per_day' => null, 'patient_self_cancel' => true, 'patient_cancel_notice_hours' => 12, 'patient_self_reschedule' => true],
    'packages' => [
        ['code' => 'gel_polish_5', 'service' => 'gel_polish_hands', 'sessions' => 5, 'price' => 125, 'validity_days' => 180],
    ],
    'vouchers' => [30, 50],
    'messages' => ['confirmation', 'reminder_24h', 'thanks_review', 'birthday', 'rebook_reminder'],
    'tags' => [
        ['code' => 'vip', 'color' => 'warning'],
        ['code' => 'regular', 'color' => 'success'],
        ['code' => 'new_client', 'color' => 'info'],
        ['code' => 'prefers_gel', 'color' => 'primary'],
    ],
    'forms' => [
        'intake' => [
            'fields' => [
                ['code' => 'how_found', 'type' => 'text', 'required' => false],
                ['code' => 'preferred_contact', 'type' => 'text', 'required' => false],
                ['code' => 'photo_consent', 'type' => 'consent', 'required' => false],
            ],
        ],
    ],
    'checklist' => ['add_staff', 'set_hours', 'review_prices', 'publish_profile', 'test_booking', 'connect_reminders'],
];
