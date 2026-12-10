<?php

// Tattoo i piercing: obavezan depozit za tetoviranje (bez plana s depozitima usluge ostaju na potvrdu
// osoblja), upitnik i potvrda punoljetnosti, aftercare uz uslugu. Reference slika i višesesijski
// dizajn su buduće mogućnosti (`requires`); do tada se preskaču uz poruku.
return [
    'key' => 'tattoo',
    'version' => 1,
    'recommended_plan' => 'pro',
    'terminology' => ['client' => 'client', 'resource' => 'station'],
    'requires' => ['reference_upload', 'multi_session_design'],
    'deposit_required_groups' => ['tattoo'],
    'groups' => ['consult', 'tattoo', 'piercing', 'followup'],
    'services' => [
        ['code' => 'consultation_free', 'group' => 'consult', 'duration' => 20, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 0]],
        ['code' => 'consultation_paid', 'group' => 'consult', 'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 30]],
        ['code' => 'tattoo_small', 'group' => 'tattoo', 'duration' => 120, 'buffer_before' => 15, 'buffer_after' => 30, 'price' => ['range', 80, 150], 'deposit' => ['fixed', 50], 'booking_mode' => 'indirect', 'aftercare' => 'tattoo'],
        ['code' => 'tattoo_medium', 'group' => 'tattoo', 'duration' => 240, 'buffer_before' => 15, 'buffer_after' => 30, 'price' => ['range', 150, 350], 'deposit' => ['fixed', 100], 'booking_mode' => 'indirect', 'aftercare' => 'tattoo'],
        ['code' => 'tattoo_large', 'group' => 'tattoo', 'duration' => 360, 'buffer_before' => 15, 'buffer_after' => 30, 'price' => ['range', 300, 800], 'deposit' => ['percent', 30], 'booking_mode' => 'indirect', 'aftercare' => 'tattoo'],
        ['code' => 'tattoo_flash', 'group' => 'tattoo', 'duration' => 90, 'buffer_before' => 15, 'buffer_after' => 30, 'price' => ['fixed', 70], 'deposit' => ['fixed', 30], 'aftercare' => 'tattoo'],
        ['code' => 'tattoo_touchup', 'group' => 'tattoo', 'duration' => 90, 'buffer_before' => 15, 'buffer_after' => 30, 'price' => ['range', 40, 100], 'deposit' => ['fixed', 30], 'aftercare' => 'tattoo'],
        ['code' => 'tattoo_multi_session', 'group' => 'tattoo', 'duration' => 240, 'buffer_before' => 15, 'buffer_after' => 30, 'price' => ['estimate'], 'deposit' => ['fixed', 100], 'booking_mode' => 'indirect', 'aftercare' => 'tattoo', 'requires' => ['multi_session_design']],
        ['code' => 'piercing_ear', 'group' => 'piercing', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['range', 25, 60], 'aftercare' => 'piercing'],
        ['code' => 'piercing_nose', 'group' => 'piercing', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['range', 30, 70], 'aftercare' => 'piercing'],
        ['code' => 'piercing_other', 'group' => 'piercing', 'duration' => 30, 'buffer_before' => 0, 'buffer_after' => 15, 'price' => ['range', 35, 80], 'aftercare' => 'piercing'],
        ['code' => 'jewelry_change', 'group' => 'piercing', 'duration' => 15, 'buffer_before' => 0, 'buffer_after' => 10, 'price' => ['fixed', 10]],
        ['code' => 'followup_check', 'group' => 'followup', 'duration' => 15, 'buffer_before' => 0, 'buffer_after' => 5, 'price' => ['fixed', 0]],
    ],
    'resources' => [
        ['code' => 'tattoo_station', 'type' => 'chair', 'count' => 2, 'groups' => ['tattoo', 'consult', 'followup']],
        ['code' => 'piercing_room', 'type' => 'room', 'count' => 1, 'groups' => ['piercing']],
    ],
    'opening_hours' => [2 => ['11:00', '19:00'], 3 => ['11:00', '19:00'], 4 => ['11:00', '19:00'], 5 => ['11:00', '19:00'], 6 => ['10:00', '17:00']],
    'booking_rules' => ['min_notice_minutes' => 1440, 'max_advance_days' => 180, 'max_bookings_per_day' => null, 'patient_self_cancel' => true, 'patient_cancel_notice_hours' => 48, 'patient_self_reschedule' => true],
    'packages' => [],
    'vouchers' => [50, 100],
    'messages' => ['confirmation', 'reminder_24h', 'thanks_review', 'birthday', 'deposit_policy', 'aftercare', 'followup_invite'],
    'tags' => [
        ['code' => 'regular', 'color' => 'success'],
        ['code' => 'new_client', 'color' => 'info'],
        ['code' => 'deposit_paid', 'color' => 'primary'],
        ['code' => 'age_verified', 'color' => 'success'],
        ['code' => 'late_cancel', 'color' => 'danger'],
    ],
    'forms' => [
        'intake' => [
            'fields' => [
                ['code' => 'design_idea', 'type' => 'longtext', 'required' => false],
                ['code' => 'placement', 'type' => 'text', 'required' => false],
                ['code' => 'size_cm', 'type' => 'text', 'required' => false],
                ['code' => 'reference_images', 'type' => 'file', 'required' => false, 'requires' => ['reference_upload']],
                ['code' => 'age_confirm', 'type' => 'consent', 'required' => true],
                ['code' => 'document_checked', 'type' => 'bool', 'required' => false],
                ['code' => 'aftercare_ack', 'type' => 'consent', 'required' => true],
                ['code' => 'health_consent', 'type' => 'consent', 'required' => false, 'scope' => 'health'],
                ['code' => 'allergies', 'type' => 'text', 'required' => false, 'health' => true],
                ['code' => 'medications', 'type' => 'text', 'required' => false, 'health' => true],
            ],
        ],
    ],
    'checklist' => ['add_staff', 'set_hours', 'review_prices', 'set_deposit', 'age_policy', 'portfolio', 'publish_profile', 'test_booking', 'connect_reminders'],
];
