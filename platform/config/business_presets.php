<?php

// Postavke presetova djelatnosti (spec 005). Sami presetovi su u config/presets/<kljuc>.php i
// deklarativni su: tekstovi su kljucevi prevoda u lang/<jezik>/presets.php, brojevi su u BAM.
return [
    // Valuta u kojoj su napisane cijene u presetima.
    'base_currency' => 'BAM',

    // Orijentacioni kursevi i korak zaokruzivanja za biznise u drugim valutama. Cijene su okvirne i
    // biznis ih podesava; ovo samo sprjecava da "25 BAM" postane "25 RSD".
    'currencies' => [
        'BAM' => ['rate' => 1.0, 'step' => 1],
        'EUR' => ['rate' => 0.5, 'step' => 0.5],
        'RSD' => ['rate' => 60.0, 'step' => 100],
        'MKD' => ['rate' => 31.0, 'step' => 50],
    ],

    // Mogucnosti jezgra koje preset moze zatraziti (`requires`). Stavka (usluga, polje, paket) koja
    // trazi mogucnost koje nema u ovoj listi se preskace uz jasnu poruku; preset se primjenjuje bez nje.
    // Kad jezgro dobije mogucnost, dodaje se ovdje i stavke se ukljucuju bez izmjene presetova.
    'supported_capabilities' => ['restaurant_tables', 'passive_phases', 'group_sessions'],

    // Svi kodovi mogucnosti koje preset smije navesti u `requires`.
    'known_capabilities' => ['multi_resource_booking', 'reference_upload', 'multi_session_design', 'group_sessions', 'passive_phases', 'structured_progress', 'seasonal_offers', 'restaurant_tables'],

    // Jedini presetovi sa zdravstvenim poljima (opciono, uz saglasnost). Svi ostali (i uvezeni/vlastiti)
    // ne smiju sadrzati zdravstvena pitanja (PresetValidator).
    'health_allowed' => ['physio', 'massage_spa', 'tattoo'],

    // Verzija teksta saglasnosti uz samoprijavu (spec 004 X15); mijenja se kad se promijeni tekst saglasnosti.
    'intake_consent_version' => '2026-12-1',

    // Podrazumijevane sekcije pri samoprijavi biznisa (vlasnik ih kasnije moze dopuniti).
    'signup_sections' => ['services', 'resources', 'rules', 'messages', 'tags', 'forms', 'packages', 'vouchers', 'tables'],
];
