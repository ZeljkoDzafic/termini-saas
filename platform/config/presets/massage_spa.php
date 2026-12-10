<?php

// Masaža, spa i wellness: trajanja 30/45/60/90, buffer za pripremu sobe, sobe i kabine kao resursi,
// poklon bonovi i paketi. Masaža za dvoje traži rezervaciju dva resursa istovremeno (nije u jezgru).
return [
    'key' => 'massage_spa',
    'version' => 1,
    'recommended_plan' => 'pro',
    'terminology' => ['client' => 'client', 'resource' => 'room'],
    'requires' => ['multi_resource_booking', 'seasonal_offers'],
    'groups' => ['massage', 'spa', 'couples'],
    'services' => [
        ['code' => 'back_neck_30', 'group' => 'massage', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 30]],
        ['code' => 'classic_60', 'group' => 'massage', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['fixed', 55]],
        ['code' => 'classic_90', 'group' => 'massage', 'duration' => 90, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['fixed', 80]],
        ['code' => 'sport_60', 'group' => 'massage', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['fixed', 60]],
        ['code' => 'relax_60', 'group' => 'massage', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['fixed', 55]],
        ['code' => 'aroma_60', 'group' => 'massage', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['fixed', 65]],
        ['code' => 'hot_stone_75', 'group' => 'massage', 'duration' => 75, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['fixed', 80]],
        ['code' => 'lymph_drainage_60', 'group' => 'massage', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['fixed', 65]],
        ['code' => 'foot_reflex_45', 'group' => 'massage', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 40]],
        ['code' => 'body_scrub_45', 'group' => 'spa', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 20, 'price' => ['fixed', 45]],
        ['code' => 'spa_ritual_120', 'group' => 'spa', 'duration' => 120, 'buffer_before' => 0, 'buffer_after' => 20, 'price' => ['fixed', 130]],
        ['code' => 'couples_60', 'group' => 'couples', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 20, 'price' => ['fixed', 120], 'requires' => ['multi_resource_booking']],
        ['code' => 'couples_90', 'group' => 'couples', 'duration' => 90, 'buffer_before' => 0, 'buffer_after' => 20, 'price' => ['fixed', 170], 'requires' => ['multi_resource_booking']],
    ],
    'resources' => [
        ['code' => 'massage_room', 'type' => 'room', 'count' => 3, 'groups' => ['massage']],
        ['code' => 'spa_cabin', 'type' => 'room', 'count' => 1, 'groups' => ['spa']],
        ['code' => 'couples_room', 'type' => 'room', 'count' => 1, 'groups' => ['couples'], 'requires' => ['multi_resource_booking']],
    ],
    'opening_hours' => [1 => ['09:00', '20:00'], 2 => ['09:00', '20:00'], 3 => ['09:00', '20:00'], 4 => ['09:00', '20:00'], 5 => ['09:00', '20:00'], 6 => ['10:00', '18:00']],
    'booking_rules' => ['min_notice_minutes' => 180, 'max_advance_days' => 60, 'max_bookings_per_day' => null, 'patient_self_cancel' => true, 'patient_cancel_notice_hours' => 24, 'patient_self_reschedule' => true],
    'packages' => [
        ['code' => 'classic_5', 'service' => 'classic_60', 'sessions' => 5, 'price' => 250, 'validity_days' => 180],
        ['code' => 'classic_10', 'service' => 'classic_60', 'sessions' => 10, 'price' => 470, 'validity_days' => 365],
        ['code' => 'relax_3', 'service' => 'relax_60', 'sessions' => 3, 'price' => 150, 'validity_days' => 120],
    ],
    'vouchers' => [50, 80, 100, 150],
    'messages' => ['confirmation', 'reminder_24h', 'thanks_review', 'birthday', 'gift_voucher', 'arrival_info'],
    'tags' => [
        ['code' => 'vip', 'color' => 'warning'],
        ['code' => 'regular', 'color' => 'success'],
        ['code' => 'new_client', 'color' => 'info'],
        ['code' => 'gift_voucher_holder', 'color' => 'primary'],
    ],
    'forms' => [
        'intake' => [
            'fields' => [
                ['code' => 'visit_goal', 'type' => 'text', 'required' => false],
                ['code' => 'health_consent', 'type' => 'consent', 'required' => false, 'scope' => 'health'],
                ['code' => 'contraindications', 'type' => 'longtext', 'required' => false, 'health' => true],
                ['code' => 'oil_allergy', 'type' => 'text', 'required' => false, 'health' => true],
            ],
        ],
        'client_fields' => [
            'fields' => [
                ['code' => 'pressure', 'type' => 'choice', 'required' => false, 'options' => ['light', 'medium', 'firm']],
                ['code' => 'quiet_room', 'type' => 'bool', 'required' => false],
                ['code' => 'preferred_therapist', 'type' => 'text', 'required' => false],
            ],
        ],
    ],
    'checklist' => ['add_staff', 'set_hours', 'review_prices', 'gift_vouchers', 'publish_profile', 'test_booking', 'connect_reminders'],
];
