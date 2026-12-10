<?php

// Instruktor i časovi (tutor): individualni časovi, probni čas, priprema ispita, online čas.
return [
    'key' => 'tutor',
    'version' => 1,
    'recommended_plan' => 'start',
    'terminology' => ['client' => 'client', 'resource' => 'room'],
    'requires' => [],
    'groups' => ['lessons'],
    'services' => [
        ['code' => 'trial_lesson', 'group' => 'lessons', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 10]],
        ['code' => 'lesson_45', 'group' => 'lessons', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 20]],
        ['code' => 'lesson_60', 'group' => 'lessons', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 25]],
        ['code' => 'lesson_90', 'group' => 'lessons', 'duration' => 90, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 35]],
        ['code' => 'exam_prep', 'group' => 'lessons', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 30]],
        ['code' => 'online_lesson', 'group' => 'lessons', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 22]],
    ],
    'resources' => [
        ['code' => 'classroom', 'type' => 'room', 'count' => 1],
    ],
    'opening_hours' => [1 => ['14:00', '20:00'], 2 => ['14:00', '20:00'], 3 => ['14:00', '20:00'], 4 => ['14:00', '20:00'], 5 => ['14:00', '19:00'], 6 => ['09:00', '14:00']],
    'booking_rules' => ['min_notice_minutes' => 240, 'max_advance_days' => 30, 'max_bookings_per_day' => null, 'patient_self_cancel' => true, 'patient_cancel_notice_hours' => 12, 'patient_self_reschedule' => true],
    'packages' => [
        ['code' => 'lessons_10', 'service' => 'lesson_60', 'sessions' => 10, 'price' => 220, 'validity_days' => 120],
    ],
    'vouchers' => [25, 50],
    'messages' => ['confirmation', 'reminder_24h', 'thanks_review', 'birthday', 'homework_reminder'],
    'tags' => [
        ['code' => 'student', 'color' => 'info'],
        ['code' => 'exam_prep', 'color' => 'warning'],
        ['code' => 'parent_contact', 'color' => 'primary'],
        ['code' => 'regular', 'color' => 'success'],
    ],
    'forms' => [
        'intake' => [
            'fields' => [
                ['code' => 'subject', 'type' => 'text', 'required' => true],
                ['code' => 'grade_level', 'type' => 'text', 'required' => false],
                ['code' => 'goals', 'type' => 'longtext', 'required' => false],
                ['code' => 'guardian_name', 'type' => 'text', 'required' => false],
            ],
        ],
    ],
    'checklist' => ['add_staff', 'set_hours', 'review_prices', 'publish_profile', 'test_booking', 'connect_reminders'],
];
