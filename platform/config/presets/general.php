<?php

// Prazno / opšte: minimalan početni skup za djelatnost koje nema svoj preset.
return [
    'key' => 'general',
    'version' => 1,
    'recommended_plan' => 'free',
    'terminology' => ['client' => 'client', 'resource' => 'room'],
    'requires' => [],
    'groups' => ['main'],
    'services' => [
        ['code' => 'consultation', 'group' => 'main', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['estimate']],
        ['code' => 'appointment_30', 'group' => 'main', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['estimate']],
        ['code' => 'appointment_60', 'group' => 'main', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['estimate']],
    ],
    'resources' => [
        ['code' => 'room', 'type' => 'room', 'count' => 1],
    ],
    'opening_hours' => [1 => ['09:00', '17:00'], 2 => ['09:00', '17:00'], 3 => ['09:00', '17:00'], 4 => ['09:00', '17:00'], 5 => ['09:00', '17:00']],
    'booking_rules' => ['min_notice_minutes' => 120, 'max_advance_days' => 60, 'max_bookings_per_day' => null, 'patient_self_cancel' => true, 'patient_cancel_notice_hours' => 24, 'patient_self_reschedule' => true],
    'packages' => [],
    'vouchers' => [],
    'messages' => ['confirmation', 'reminder_24h', 'thanks_review', 'birthday'],
    'tags' => [
        ['code' => 'vip', 'color' => 'warning'],
        ['code' => 'regular', 'color' => 'success'],
        ['code' => 'new_client', 'color' => 'info'],
    ],
    'forms' => [
        'intake' => [
            'fields' => [
                ['code' => 'how_found', 'type' => 'text', 'required' => false],
                ['code' => 'preferred_contact', 'type' => 'text', 'required' => false],
            ],
        ],
    ],
    'checklist' => ['add_staff', 'set_hours', 'review_prices', 'publish_profile', 'test_booking', 'connect_reminders'],
];
