<?php

return [

    'nav' => 'API pristup',
    'create' => 'Novi ključ',
    'name' => 'Naziv (npr. web sajt)',
    'scopes' => 'Dozvole',
    'lifetime' => 'Važi (dana)',
    'intro' => 'API ključevi omogućavaju vašem sajtu ili sistemu čitanje lokacija i zauzetosti termina, bez podataka o klijentima. Ključ važi samo za ovaj biznis.',
    'docs' => 'Dokumentacija',
    'secret_title' => 'Vaš novi ključ',
    'secret_hint' => 'Kopirajte ga sada: prikazuje se samo jednom i ne može se ponovo pročitati.',
    'secret_done' => 'Kopirao sam ključ',
    'expires' => 'Ističe :date',
    'last_used' => 'Zadnja upotreba :date',
    'never_used' => 'Nikad korišten',
    'status_revoked' => 'opozvan',
    'status_expired' => 'istekao',
    'rotate' => 'Rotiraj',
    'rotate_confirm' => 'Napravit će se novi ključ, a stari važi još 24 sata. Nastaviti?',
    'revoke' => 'Opozovi',
    'revoke_confirm' => 'Ključ prestaje važiti odmah. Nastaviti?',
    'revoked' => 'Ključ je opozvan',
    'empty' => 'Nema API ključeva.',
    'docs_title' => 'API dokumentacija',
    'docs_intro' => 'Javni, klijentski i integracioni API platforme NađiTermin. Spisak je generisan iz službenog ugovora (OpenAPI) i prikazuje samo ono što API zaista nudi.',
    'docs_auth' => 'Integracioni pozivi koriste API ključ biznisa u zaglavlju Authorization: Bearer. Ključ izdaje vlasnik biznisa u panelu, a tajna se prikazuje samo jednom.',
    'docs_raw' => 'Preuzmi openapi.yaml',
    'docs_open' => 'Javno',
    'docs_secured' => 'Zahtijeva autentikaciju',

];
