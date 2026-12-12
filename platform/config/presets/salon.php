<?php

// Frizerski i kozmetički salon: frizer, barber, lice/tijelo, trepavice i obrve u jednom presetu.
// Biznis isključuje podgrupe koje ne radi (npr. samo `barber`). Farbanje i slične usluge imaju pasivne faze
// (`phases`: [vrsta, minute]; osoblje je slobodno dok boja djeluje, a stolica ostaje zauzeta); zbir faza je trajanje usluge.
return [
    'key' => 'salon',
    'version' => 1,
    'recommended_plan' => 'start',
    'terminology' => ['client' => 'client', 'resource' => 'chair'],
    'requires' => ['passive_phases'],
    'groups' => ['hair', 'barber', 'face', 'body', 'lashes_brows'],
    'services' => [
        ['code' => 'womens_cut', 'group' => 'hair', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['range', 20, 40]],
        ['code' => 'kids_cut', 'group' => 'hair', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 10]],
        ['code' => 'blow_dry', 'group' => 'hair', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['range', 12, 25]],
        ['code' => 'updo', 'group' => 'hair', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['range', 40, 80]],
        ['code' => 'color_root', 'group' => 'hair', 'duration' => 90, 'buffer_before' => 0, 'buffer_after' => 10, 'phases' => [['active', 25], ['passive', 35], ['active', 30]], 'price' => ['range', 40, 70]],
        ['code' => 'color_full', 'group' => 'hair', 'duration' => 120, 'buffer_before' => 0, 'buffer_after' => 10, 'phases' => [['active', 40], ['passive', 40], ['active', 40]], 'price' => ['range', 60, 120]],
        ['code' => 'highlights', 'group' => 'hair', 'duration' => 150, 'buffer_before' => 0, 'buffer_after' => 10, 'phases' => [['active', 50], ['passive', 50], ['active', 50]], 'price' => ['range', 80, 160]],
        ['code' => 'balayage', 'group' => 'hair', 'duration' => 180, 'buffer_before' => 0, 'buffer_after' => 10, 'phases' => [['active', 60], ['passive', 60], ['active', 60]], 'price' => ['range', 120, 250]],
        ['code' => 'hair_treatment', 'group' => 'hair', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 5, 'phases' => [['active', 15], ['passive', 15], ['active', 15]], 'price' => ['range', 25, 60]],
        ['code' => 'keratin', 'group' => 'hair', 'duration' => 120, 'buffer_before' => 0, 'buffer_after' => 10, 'phases' => [['active', 45], ['passive', 30], ['active', 45]], 'price' => ['range', 100, 200]],
        ['code' => 'mens_cut', 'group' => 'barber', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 15]],
        ['code' => 'beard_trim', 'group' => 'barber', 'duration' => 20, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 10]],
        ['code' => 'mens_cut_beard', 'group' => 'barber', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 22]],
        ['code' => 'hot_shave', 'group' => 'barber', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 15]],
        ['code' => 'facial_cleansing', 'group' => 'face', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 50]],
        ['code' => 'facial_care', 'group' => 'face', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['range', 35, 70]],
        ['code' => 'makeup_day', 'group' => 'face', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['range', 30, 50]],
        ['code' => 'makeup_bridal', 'group' => 'face', 'duration' => 90, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['range', 80, 150], 'deposit' => ['percent', 30]],
        ['code' => 'wax_legs', 'group' => 'body', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['range', 20, 35]],
        ['code' => 'wax_underarm', 'group' => 'body', 'duration' => 15, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 8]],
        ['code' => 'wax_bikini', 'group' => 'body', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['range', 15, 30]],
        ['code' => 'brow_shaping', 'group' => 'lashes_brows', 'duration' => 20, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 10]],
        ['code' => 'brow_tint', 'group' => 'lashes_brows', 'duration' => 25, 'buffer_before' => 0, 'buffer_after' => 5, 'phases' => [['active', 10], ['passive', 5], ['active', 10]], 'price' => ['fixed', 10]],
        ['code' => 'lash_tint', 'group' => 'lashes_brows', 'duration' => 25, 'buffer_before' => 0, 'buffer_after' => 5, 'phases' => [['active', 10], ['passive', 5], ['active', 10]], 'price' => ['fixed', 12]],
        ['code' => 'lash_lift', 'group' => 'lashes_brows', 'duration' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 60]],
        ['code' => 'lash_extension', 'group' => 'lashes_brows', 'duration' => 120, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['range', 80, 120]],
        ['code' => 'lash_refill', 'group' => 'lashes_brows', 'duration' => 75, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['range', 40, 70]],
    ],
    'resources' => [
        ['code' => 'hair_chair', 'type' => 'chair', 'count' => 3, 'groups' => ['hair']],
        ['code' => 'barber_chair', 'type' => 'chair', 'count' => 2, 'groups' => ['barber']],
        ['code' => 'wash_station', 'type' => 'equipment', 'count' => 1, 'groups' => ['hair', 'barber']],
        ['code' => 'treatment_room', 'type' => 'room', 'count' => 1, 'groups' => ['face', 'body', 'lashes_brows']],
    ],
    'opening_hours' => [1 => ['09:00', '19:00'], 2 => ['09:00', '19:00'], 3 => ['09:00', '19:00'], 4 => ['09:00', '19:00'], 5 => ['09:00', '19:00'], 6 => ['09:00', '15:00']],
    'booking_rules' => ['min_notice_minutes' => 120, 'max_advance_days' => 60, 'max_bookings_per_day' => null, 'patient_self_cancel' => true, 'patient_cancel_notice_hours' => 12, 'patient_self_reschedule' => true],
    'packages' => [
        ['code' => 'facial_5', 'service' => 'facial_cleansing', 'sessions' => 5, 'price' => 225, 'validity_days' => 365],
        ['code' => 'lash_refill_4', 'service' => 'lash_refill', 'sessions' => 4, 'price' => 180, 'validity_days' => 180],
    ],
    'vouchers' => [30, 50, 100],
    'messages' => ['confirmation', 'reminder_24h', 'thanks_review', 'birthday', 'rebook_reminder'],
    'tags' => [
        ['code' => 'vip', 'color' => 'warning'],
        ['code' => 'regular', 'color' => 'success'],
        ['code' => 'new_client', 'color' => 'info'],
        ['code' => 'bridal', 'color' => 'primary'],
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
