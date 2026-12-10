<?php

// Fizioterapija: procjena, terapija, vježbe, kućna posjeta (putno vrijeme kao buffer), paketi sesija.
// Zdravstveni upitnik je OPCION i uz saglasnost (polja `health`); bez saglasnosti se ne popunjava.
// Napredak po sesiji: postojeće bilješke klijenta; strukturirano praćenje napretka je buduća mogućnost.
return [
    'key' => 'physio',
    'version' => 1,
    'recommended_plan' => 'pro',
    'terminology' => ['client' => 'patient', 'resource' => 'room'],
    'requires' => ['structured_progress'],
    'groups' => ['assessment', 'therapy', 'exercise', 'home'],
    'services' => [
        ['code' => 'initial_assessment', 'group' => 'assessment', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 50]],
        ['code' => 'follow_up_assessment', 'group' => 'assessment', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 30]],
        ['code' => 'therapy_30', 'group' => 'therapy', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 35]],
        ['code' => 'therapy_45', 'group' => 'therapy', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 45]],
        ['code' => 'manual_therapy', 'group' => 'therapy', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['range', 40, 60]],
        ['code' => 'electro_ultrasound', 'group' => 'therapy', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 25]],
        ['code' => 'kinesio_taping', 'group' => 'therapy', 'duration' => 20, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 20]],
        ['code' => 'supervised_exercise', 'group' => 'exercise', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 25]],
        ['code' => 'home_visit', 'group' => 'home', 'duration' => 60, 'buffer_before' => 30, 'buffer_after' => 30, 'price' => ['fixed', 70]],
    ],
    'resources' => [
        ['code' => 'treatment_room', 'type' => 'room', 'count' => 2, 'groups' => ['assessment', 'therapy']],
        ['code' => 'exercise_area', 'type' => 'room', 'count' => 1, 'groups' => ['exercise']],
        ['code' => 'electro_device', 'type' => 'equipment', 'count' => 1, 'groups' => ['therapy']],
    ],
    'opening_hours' => [1 => ['08:00', '18:00'], 2 => ['08:00', '18:00'], 3 => ['08:00', '18:00'], 4 => ['08:00', '18:00'], 5 => ['08:00', '16:00'], 6 => ['08:00', '13:00']],
    'booking_rules' => ['min_notice_minutes' => 240, 'max_advance_days' => 90, 'max_bookings_per_day' => null, 'patient_self_cancel' => true, 'patient_cancel_notice_hours' => 24, 'patient_self_reschedule' => true],
    'packages' => [
        ['code' => 'therapy_5', 'service' => 'therapy_45', 'sessions' => 5, 'price' => 200, 'validity_days' => 120],
        ['code' => 'therapy_10', 'service' => 'therapy_45', 'sessions' => 10, 'price' => 380, 'validity_days' => 180],
        ['code' => 'exercise_10', 'service' => 'supervised_exercise', 'sessions' => 10, 'price' => 220, 'validity_days' => 120],
    ],
    'vouchers' => [50, 100],
    'messages' => ['confirmation', 'reminder_24h', 'thanks_review', 'birthday', 'exercise_reminder', 'control_reminder', 'cancellation_policy'],
    'tags' => [
        ['code' => 'regular', 'color' => 'success'],
        ['code' => 'new_client', 'color' => 'info'],
        ['code' => 'with_referral', 'color' => 'primary'],
        ['code' => 'package_active', 'color' => 'warning'],
    ],
    'forms' => [
        'intake' => [
            'fields' => [
                ['code' => 'visit_reason', 'type' => 'longtext', 'required' => false],
                ['code' => 'referral_note', 'type' => 'longtext', 'required' => false],
                ['code' => 'health_consent', 'type' => 'consent', 'required' => false, 'scope' => 'health'],
                ['code' => 'pain_areas', 'type' => 'text', 'required' => false, 'health' => true],
                ['code' => 'conditions', 'type' => 'longtext', 'required' => false, 'health' => true],
                ['code' => 'medications', 'type' => 'text', 'required' => false, 'health' => true],
                ['code' => 'previous_injuries', 'type' => 'longtext', 'required' => false, 'health' => true],
            ],
        ],
    ],
    'checklist' => ['add_staff', 'set_hours', 'review_prices', 'consent_wording', 'publish_profile', 'test_booking', 'connect_reminders'],
];
