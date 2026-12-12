<?php

// Restoran, kafić, pekara/bar (spec 006): rezervacija stolova. Nema usluga ni cijena (fiskalizacija i porez su van dosega): preset daje
// zone, stolove, smjene i trajanje boravka kao PRIMJER koji vlasnik prilagođava u "Postavke stolova". `groups` su kategorije lokala;
// zone, stolovi i smjene se kreiraju samo za izabrane kategorije. Dani smjena su ISO (1 = ponedjeljak ... 7 = nedjelja).
return [
    'key' => 'restaurant',
    'version' => 1,
    'recommended_plan' => 'start',
    'terminology' => ['client' => 'client', 'resource' => 'table'],
    'requires' => ['restaurant_tables'],
    'groups' => ['restaurant', 'cafe', 'bakery_bar'],
    'services' => [],
    'resources' => [],
    'opening_hours' => [0 => ['11:00', '23:00'], 1 => ['11:00', '23:00'], 2 => ['11:00', '23:00'], 3 => ['11:00', '23:00'], 4 => ['11:00', '23:00'], 5 => ['11:00', '23:30'], 6 => ['11:00', '23:30']],
    'booking_rules' => ['min_notice_minutes' => 60, 'max_advance_days' => 60, 'max_bookings_per_day' => null, 'patient_self_cancel' => true, 'patient_cancel_notice_hours' => 4, 'patient_self_reschedule' => true],
    'packages' => [],
    'vouchers' => [],
    'messages' => ['confirmation', 'reminder_24h', 'thanks_review'],
    'tags' => [
        ['code' => 'regular', 'color' => 'success'],
        ['code' => 'vip', 'color' => 'warning'],
    ],
    'forms' => [],
    'tables' => [
        'settings' => ['slot_interval_min' => 15, 'buffer_min' => 10, 'default_dwell_min' => 90, 'max_party_size' => 10, 'max_advance_days' => 60],
        'dwell' => [[1, 2, 60], [3, 4, 90], [5, 8, 120], [9, 20, 150]],
        'areas' => [
            ['code' => 'hall', 'groups' => ['restaurant', 'cafe', 'bakery_bar']],
            ['code' => 'terrace', 'groups' => ['restaurant', 'cafe']],
            ['code' => 'garden', 'groups' => ['restaurant']],
        ],
        'tables' => [
            ['code' => 'h2', 'area' => 'hall', 'count' => 4, 'min' => 1, 'max' => 2, 'chain' => true, 'groups' => ['restaurant']],
            ['code' => 'h4', 'area' => 'hall', 'count' => 4, 'min' => 2, 'max' => 4, 'chain' => true, 'groups' => ['restaurant']],
            ['code' => 'h6', 'area' => 'hall', 'count' => 2, 'min' => 4, 'max' => 6, 'chain' => true, 'groups' => ['restaurant']],
            ['code' => 'b2', 'area' => 'hall', 'count' => 6, 'min' => 1, 'max' => 2, 'chain' => true, 'groups' => ['cafe', 'bakery_bar']],
            ['code' => 't4', 'area' => 'terrace', 'count' => 4, 'min' => 2, 'max' => 4, 'chain' => true, 'groups' => ['restaurant', 'cafe']],
            ['code' => 'g6', 'area' => 'garden', 'count' => 2, 'min' => 4, 'max' => 6, 'chain' => true, 'groups' => ['restaurant']],
        ],
        'shifts' => [
            ['code' => 'lunch', 'days' => [1, 2, 3, 4, 5, 6, 7], 'starts' => '12:00', 'last' => '14:30', 'ends' => '16:00', 'groups' => ['restaurant']],
            ['code' => 'dinner', 'days' => [1, 2, 3, 4, 5, 6, 7], 'starts' => '18:00', 'last' => '21:30', 'ends' => '23:00', 'groups' => ['restaurant']],
            ['code' => 'allday', 'days' => [1, 2, 3, 4, 5, 6, 7], 'starts' => '08:00', 'last' => '21:00', 'ends' => '22:00', 'groups' => ['cafe', 'bakery_bar']],
        ],
    ],
    'checklist' => ['set_hours', 'publish_profile', 'test_booking', 'connect_reminders'],
];
