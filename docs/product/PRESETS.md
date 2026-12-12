# Presetovi djelatnosti — kako dodati novi preset

Preset je deklarativni "šablon biznisa": usluge, resursi, radno vrijeme, pravila, poruke, oznake,
obrasci i paketi koje vlasnik primjenjuje jednim klikom i zatim mijenja. Specifikacija:
`.specify/specs/005-business-presets/`.

## Ugrađeni presetovi

| Ključ | Djelatnost | Napomena |
| --- | --- | --- |
| `salon` | Frizerski i kozmetički salon | podgrupe `hair`, `barber`, `face`, `body`, `lashes_brows`; biznis isključuje one koje ne radi |
| `nails` | Nokti | dugi termini, buffer za čišćenje, sto sa lampom kao resurs |
| `physio` | Fizioterapija | paketi sesija, pravilo 24 h, opcioni zdravstveni upitnik uz saglasnost, terminologija "pacijent" |
| `massage_spa` | Masaža, spa i wellness | buffer za pripremu sobe, paketi, poklon bonovi, CRM polja (pritisak, tišina) |
| `tattoo` | Tattoo i piercing | obavezan depozit za tetoviranje, 18+ i aftercare, upitnik uz saglasnost |
| `fitness` | Personalni trener, joga, pilates | individualni termini; grupni čas traži `group_sessions` |
| `pet_grooming` | Pet grooming | kupanje i šišanje po veličini, podaci o ljubimcu |
| `tutor` | Instruktor i časovi | probni čas, paketi časova |
| `general` | Prazno / opšte | konsultacija i dva opšta termina |

## Dodavanje novog preseta

1. Napravi `platform/config/presets/<kljuc>.php` (ključ: `^[a-z][a-z0-9_]{1,39}$`). Struktura (vidi
   `config/presets/nails.php` kao najkraći primjer):

```php
return [
    'key' => 'moj_preset',
    'version' => 1,
    'recommended_plan' => 'start',                    // free|start|pro|business
    'terminology' => ['client' => 'client', 'resource' => 'chair'],   // client|patient; chair|table|room|station|studio
    'requires' => [],                                  // mogućnosti jezgra koje preset želi (vidi dolje)
    'deposit_required_groups' => [],                   // podgrupe čije usluge MORAJU imati depozit
    'groups' => ['main'],                              // podgrupe usluga (biznis ih isključuje)
    'services' => [[
        'code' => 'cut', 'group' => 'main',
        'duration' => 45, 'buffer_before' => 0, 'buffer_after' => 5,        // minute
        'price' => ['range', 20, 40],                  // ['fixed', x] | ['range', min, max] | ['estimate'] (BAM)
        // opciono: 'deposit' => ['fixed', 20] | ['percent', 30], 'booking_mode' => 'indirect',
        //          'aftercare' => 'tattoo', 'requires' => ['group_sessions']
    ]],
    'resources' => [['code' => 'chair', 'type' => 'chair', 'count' => 2, 'groups' => ['main']]],  // type: chair|room|equipment
    'opening_hours' => [1 => ['09:00', '17:00']],      // 0 = nedjelja ... 6 = subota
    'booking_rules' => ['min_notice_minutes' => 120, 'max_advance_days' => 60, 'max_bookings_per_day' => null,
                        'patient_self_cancel' => true, 'patient_cancel_notice_hours' => 24, 'patient_self_reschedule' => true],
    'packages' => [['code' => 'cut_5', 'service' => 'cut', 'sessions' => 5, 'price' => 90, 'validity_days' => 180]],
    'vouchers' => [30, 50],                            // samo prijedlozi iznosa
    'messages' => ['confirmation', 'reminder_24h', 'thanks_review', 'birthday'],
    'tags' => [['code' => 'vip', 'color' => 'warning']],     // gray|primary|success|warning|danger|info
    'forms' => ['intake' => ['fields' => [['code' => 'how_found', 'type' => 'text', 'required' => false]]]],
    'checklist' => ['add_staff', 'set_hours', 'review_prices', 'publish_profile', 'test_booking', 'connect_reminders'],
];
```

2. Dodaj tekstove u `lang/<jezik>/presets.php` za SVIH 7 jezika (bs, hr, sr, sr-Cyrl, mk, sl, en); ključevi:
   - `<ključ>.name`, `<ključ>.description`, `<ključ>.groups.<grupa>`
   - `<ključ>.services.<kod>`, `<ključ>.resources.<kod>`, `<ključ>.packages.<kod>`
   - `<ključ>.tags.<kod>` (ili `common.tags.<kod>`), `<ključ>.fields.<kod>` (ili `common.fields.<kod>`),
     `<ključ>.options.<kod>` (ili `common.options.<kod>`), `<ključ>.aftercare.<kod>`
   - poruke: `common.messages.<kod>.{name,body}` ili `<ključ>.messages.<kod>.{name,body}`
   - checklist: `common.checklist.<kod>` ili `<ključ>.checklist.<kod>`
   Pravila za tekst: neutralan, bez zdravstvenih tvrdnji, bez placeholdera, poruke do 1000 znakova, naziv
   poruke do 80, oznake do 40 znakova. sr-Cyrl je transliteracija sr.
3. Pokreni `vendor/bin/phpunit tests/Feature/Presets`. `PresetCatalogTest` provjerava svaki preset na
   svih 7 jezika (trajanja, cijene, kodovi, depozit, zdravstvena polja, nedostajući prevodi) i paritet ključeva.
4. Dodaj ključ u listu `KEYS` u `PresetCatalogTest` (test provjerava tačan skup presetova).

## Pravila koja validator provodi

- trajanje 5-600 min, buffer 0-120 min, cijena 0-10000, raspon `min < max`, fiksni depozit ne veći od najniže cijene, procenat 1-100;
- usluge iz `deposit_required_groups` moraju imati depozit;
- paket: 2-100 sesija, rok 1-3650 dana, `service` mora postojati;
- zdravstvena polja (`'health' => true`) samo u presetima iz `business_presets.health_allowed`
  (`physio`, `massage_spa`, `tattoo`), uvijek `required => false` i uz polje saglasnosti
  `['type' => 'consent', 'scope' => 'health']`;
- svaki tekst mora biti preveden (nepreveden ključ ostaje `presets.…` i test puca).

## Šta preset NE radi i `requires`

Ako preset treba mogućnost koje jezgro nema, navedi je u `requires` (preset-nivo) i/ili u `requires`
stavke (usluga, resurs, polje). Stavka se tada preskače uz poruku, a ostatak preseta se primjenjuje.
Poznate mogućnosti (`config/business_presets.php` `known_capabilities`):

| Kod | Šta traži | Ko ga koristi |
| --- | --- | --- |
| `passive_phases` | pasivne faze usluge (djelovanje boje) | `salon` (podržano od 2026-12-12: stavka usluge nosi `phases` = lista `[active|passive, minute]`, prva i zadnja faza su aktivne, zbir minuta je trajanje) |
| `group_sessions` | termin sa kapacitetom većim od jedan | `fitness` (podržano od 2026-12-12: stavka usluge nosi `group_capacity`, 2-500) |
| `multi_resource_booking` | rezervacija dva resursa istovremeno | `massage_spa` (masaža za dvoje, soba za dvoje) |
| `reference_upload` | upload referentnih slika uz zahtjev | `tattoo` (polje referentne slike) |
| `multi_session_design` | više sesija za isti dizajn | `tattoo` (višesesijski dizajn) |
| `structured_progress` | strukturirano praćenje napretka po sesiji | `physio` (informativno; koriste se postojeće bilješke klijenta) |
| `seasonal_offers` | sezonske ponude | `massage_spa` (informativno) |

Kad jezgro dobije mogućnost, dodaj njen kod u `business_presets.supported_capabilities`; stavke se
uključuju bez izmjene presetova.

## Ponašanje primjene (za podršku)

- Pregled (dry-run) ne upisuje ništa; primjena je jedna transakcija (greška poništa sve).
- Postojeće stavke (isti `preset_key`) se preskaču i nikad ne prepisuju; naziv poruke ili oznake koji
  već postoji (a nije iz preseta) se preskače (`name_taken`).
- Plan: depozit i paketi samo uz `deposits` / `packages` u planu; usluge sa obaveznim depozitom bez
  plana idu na potvrdu osoblja (`indirect`).
- Cijene su BAM i okvirne; za EUR/RSD/MKD preračunavaju se po kursu iz `config/business_presets.php`.
- Pravila rezervacije lokacije se postavljaju jednom po presetu, a radno vrijeme samo ako lokacija nema nijedan red.
- `preset_forms` čuva obrasce i CRM polja koje je preset postavio; još nisu povezani sa javnim
  obrascem prvog dolaska (O01 riješen: forma `intake` iz preseta pokreće javnu samoprijavu).
- Platform admin isključuje preset u Platform panelu (Presetovi); isključen preset se ne nudi, a primijenjene stavke ostaju.
- Vlasnik: Practice panel > Presetovi (sačuvaj trenutnu konfiguraciju, dupliraj, izvezi/uvezi JSON). Format
  izvoza: `{"format": "termini-preset", "schema": 1, "preset": {...}}`.
