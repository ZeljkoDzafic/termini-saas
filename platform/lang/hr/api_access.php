<?php

return [

    'nav' => 'API pristup',
    'create' => 'Novi ključ',
    'name' => 'Naziv (npr. web stranica)',
    'scopes' => 'Dozvole',
    'lifetime' => 'Vrijedi (dana)',
    'intro' => 'API ključevi omogućuju vašoj stranici ili sustavu čitanje lokacija i zauzetosti termina, bez podataka o klijentima. Ključ vrijedi samo za ovaj poslovni subjekt.',
    'docs' => 'Dokumentacija',
    'secret_title' => 'Vaš novi ključ',
    'secret_hint' => 'Kopirajte ga sada: prikazuje se samo jednom i ne može se ponovno pročitati.',
    'secret_done' => 'Kopirao sam ključ',
    'expires' => 'Istječe :date',
    'last_used' => 'Zadnja uporaba :date',
    'never_used' => 'Nikad korišten',
    'status_revoked' => 'opozvan',
    'status_expired' => 'istekao',
    'rotate' => 'Rotiraj',
    'rotate_confirm' => 'Napravit će se novi ključ, a stari vrijedi još 24 sata. Nastaviti?',
    'revoke' => 'Opozovi',
    'revoke_confirm' => 'Ključ prestaje vrijediti odmah. Nastaviti?',
    'revoked' => 'Ključ je opozvan',
    'empty' => 'Nema API ključeva.',
    'docs_title' => 'API dokumentacija',
    'docs_intro' => 'Javni, klijentski i integracijski API platforme NađiTermin. Popis je generiran iz službenog ugovora (OpenAPI) i prikazuje samo ono što API doista nudi.',
    'docs_auth' => 'Integracijski pozivi koriste API ključ poslovnog subjekta u zaglavlju Authorization: Bearer. Ključ izdaje vlasnik u panelu, a tajna se prikazuje samo jednom.',
    'docs_raw' => 'Preuzmi openapi.yaml',
    'docs_open' => 'Javno',
    'docs_secured' => 'Zahtijeva autentikaciju',

];
