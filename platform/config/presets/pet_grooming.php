<?php

// Pet grooming (veterinar-light): kupanje i šišanje po veličini ljubimca. Bez zdravstvenih podataka.
return [
    'key' => 'pet_grooming',
    'version' => 1,
    'recommended_plan' => 'start',
    'terminology' => ['client' => 'client', 'resource' => 'table'],
    'requires' => [],
    'groups' => ['bathing', 'grooming', 'extras'],
    'services' => [
        ['code' => 'bath_small', 'group' => 'bathing', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['range', 20, 30]],
        ['code' => 'bath_medium', 'group' => 'bathing', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['range', 30, 40]],
        ['code' => 'bath_large', 'group' => 'bathing', 'duration' => 90, 'buffer_before' => 0, 'buffer_after' => 20, 'price' => ['range', 40, 60]],
        ['code' => 'groom_small', 'group' => 'grooming', 'duration' => 90, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['range', 35, 50]],
        ['code' => 'groom_medium', 'group' => 'grooming', 'duration' => 120, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['range', 50, 70]],
        ['code' => 'groom_large', 'group' => 'grooming', 'duration' => 150, 'buffer_before' => 0, 'buffer_after' => 20, 'price' => ['range', 70, 100]],
        ['code' => 'deshedding', 'group' => 'extras', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['range', 25, 45]],
        ['code' => 'nail_trim', 'group' => 'extras', 'duration' => 15, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 8]],
        ['code' => 'ear_cleaning', 'group' => 'extras', 'duration' => 15, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 8]],
    ],
    'resources' => [
        ['code' => 'grooming_table', 'type' => 'chair', 'count' => 2, 'groups' => ['grooming', 'extras']],
        ['code' => 'bath_station', 'type' => 'equipment', 'count' => 1, 'groups' => ['bathing', 'grooming']],
    ],
    'opening_hours' => [1 => ['09:00', '17:00'], 2 => ['09:00', '17:00'], 3 => ['09:00', '17:00'], 4 => ['09:00', '17:00'], 5 => ['09:00', '17:00'], 6 => ['09:00', '13:00']],
    'booking_rules' => ['min_notice_minutes' => 240, 'max_advance_days' => 45, 'max_bookings_per_day' => null, 'patient_self_cancel' => true, 'patient_cancel_notice_hours' => 12, 'patient_self_reschedule' => true],
    'packages' => [
        ['code' => 'bath_5', 'service' => 'bath_medium', 'sessions' => 5, 'price' => 150, 'validity_days' => 180],
    ],
    'vouchers' => [30, 50],
    'messages' => ['confirmation', 'reminder_24h', 'thanks_review', 'birthday', 'rebook_reminder'],
    'tags' => [
        ['code' => 'regular', 'color' => 'success'],
        ['code' => 'new_client', 'color' => 'info'],
        ['code' => 'needs_muzzle', 'color' => 'danger'],
        ['code' => 'senior_pet', 'color' => 'warning'],
    ],
    'forms' => [
        'intake' => [
            'fields' => [
                ['code' => 'pet_name', 'type' => 'text', 'required' => true],
                ['code' => 'pet_species', 'type' => 'text', 'required' => false],
                ['code' => 'pet_breed', 'type' => 'text', 'required' => false],
                ['code' => 'pet_size', 'type' => 'choice', 'required' => false, 'options' => ['small', 'medium', 'large']],
                ['code' => 'vaccination_confirmed', 'type' => 'consent', 'required' => false],
            ],
        ],
    ],
    'checklist' => ['add_staff', 'set_hours', 'review_prices', 'publish_profile', 'test_booking', 'connect_reminders'],
];
