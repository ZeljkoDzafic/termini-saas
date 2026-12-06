<?php

declare(strict_types=1);

// Podesavanja za Database\Seeders\DemoSeeder (demo ordinacija, osoblje i pacijent).
//
// Zasto zaseban config a ne `env()` direktno u seederu: `config:cache` — koji produkcijski
// entrypoint pokrece pri svakom startu kontejnera — iskljucuje ucitavanje `.env` fajla, pa
// `env()` van config direktorija vraca null. Seeder bi tada uvijek mislio da prekidac nije
// postavljen. (Larastan to i prijavljuje kao gresku: `noEnvCallsOutsideOfConfig`.)

return [

    /*
    |---------------------------------------------------------------------------
    | Dozvola u produkciji
    |---------------------------------------------------------------------------
    |
    | Demo ordinacija je javno vidljiva u imeniku i pravi pet naloga sa poznatim
    | email adresama. Na produkciji sa stvarnim ordinacijama to je i smece u
    | imeniku i nalozi koje niko ne ocekuje, pa seeder tamo podrazumijevano
    | odbija da radi.
    |
    | Postavlja se na `true` samo na prezentacionoj instanci, gdje demo JESTE svrha.
    |
    */

    'allow_in_production' => env('DEMO_SEED_ALLOW', false),

    /*
    |---------------------------------------------------------------------------
    | Lozinka demo naloga
    |---------------------------------------------------------------------------
    |
    | Prazno = seeder generise nasumicnu i ispise je JEDNOM na kraju. Namjerno
    | nema zakucanog defaulta: zakucana lozinka u repou je ista lozinka na svakoj
    | instanci koja ikad pokrene seeder.
    |
    | Postavi je kad demo treba da prezivi ponovno pokretanje seedera sa istim
    | kredencijalima (npr. kad su podijeljeni klijentu prije sastanka).
    |
    */

    'password' => env('DEMO_SEED_PASSWORD'),

];
