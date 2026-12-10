# Spec 005 — Konfigurabilni presetovi djelatnosti

Status: implementirano na grani `feature/business-presets` (2026-12-10). Veže se na spec 003, priču
T-01 (biznis bira djelatnost) i T-11 (planovi).

## Cilj

Novi biznis bira djelatnost i za nekoliko klikova dobija spreman setup (usluge, resursi, radno
vrijeme, pravila, poruke, oznake, obrasci). Vlasnik sve može izmijeniti, naknadno dopuniti ili
sačuvati vlastiti preset.

## Odluke

| # | Odluka | Zašto |
| --- | --- | --- |
| D1 | Presetovi su deklarativni: `config/presets/<ključ>.php`, tekstovi su ključevi prevoda u `lang/<jezik>/presets.php` | dodavanje presta ne traži izmjenu koda; 7 jezika uz test pariteta |
| D2 | Stabilan ključ `<preset>:<kod>` u koloni `preset_key` (parcijalni UNIQUE po organizaciji) | ponovna primjena ne duplicira i ne prepisuje izmjene vlasnika |
| D3 | Cijene u presetima su BAM, okvirne; PresetPricing ih preračunava u valutu biznisa (EUR, RSD, MKD) | "25 BAM" ne smije postati "25 RSD" |
| D4 | Plan biznisa odlučuje šta se kreira: depozit i paketi samo uz funkcije `deposits` / `packages` (EntitlementService); preset se inače primjenjuje djelimično uz razlog | Free/Start ne zaobilaze plan kroz preset |
| D5 | Usluge sa obaveznim depozitom (tattoo) bez plana s depozitom ostaju na potvrdu osoblja (`indirect`) | obavezni depozit se ne smije tiho izgubiti |
| D6 | Mogućnost koju jezgro nema (`requires`: grupni termini, dva resursa istovremeno, upload referenci, pasivne faze...) se ne izmišlja: stavka se preskače uz poruku dok mogućnost ne uđe u `business_presets.supported_capabilities` | AGENTS.md: ne popunjavati rupu pretpostavkom |
| D7 | Zdravstvena polja samo u `physio`, `massage_spa`, `tattoo`, uvijek opciona i uz polje saglasnosti (`scope=health`); vlastiti/uvezeni preseti ih smiju imati samo kao kopija tih presetova | AGENTS.md: bez novih zdravstvenih pojmova, osim tamo gdje je djelatnost to traži |
| D8 | Vlastiti preset je razriješen JSON (doslovni tekstovi) u `custom_presets` (RLS); izvoz/uvoz prolaze isti validator | organizacija prenosi setup između lokacija/biznisa |
| D9 | Platformski prekidač po presetu (`preset_flags`, nije tenant tabela); isključen preset se ne nudi ni ne primjenjuje, primijenjene stavke ostaju | kontrola kvaliteta bez deploya |
| D10 | Fiskalna logika se ne dira | van dosega |

## Presetovi

`salon` (frizer + barber + lice + tijelo + trepavice/obrve, podgrupe se isključuju), `nails`,
`physio`, `massage_spa`, `tattoo`, `fitness` (personalni trener, joga, pilates), `pet_grooming`,
`tutor`, `general`. Detalji i kako dodati novi: `docs/product/PRESETS.md`.

## Ustavni checklist (§8)

### Scenario
1. Vlasnik pri registraciji bira djelatnost; po potvrdi e-pošte biznis ima usluge, resurse, radno
   vrijeme, pravila, poruke, oznake i obrasce (plan Start: bez depozita i paketa).
2. Vlasnik u panelu (Moji podaci > Presetovi) bira preset, sekcije i podgrupe, gleda pregled
   (dry-run) i primjenjuje; ponovna primjena ništa ne duplicira.
3. Vlasnik čuva trenutnu konfiguraciju kao vlastiti preset, duplicira ugrađeni, izvozi i uvozi JSON.
4. Platform admin isključuje preset (nestaje iz izbora; primijenjeno ostaje).

### Pravilo autorizacije
- Primjena, vlastiti presetovi i pregled: samo `owner_admin` aktivnog tenanta (`TenantMembershipChecker`),
  provjera i u `canAccess()` i u svakoj akciji stranice.
- Prekidač presetova: samo `is_platform_admin` (kao ostali platformski resursi).
- Tenant: sve ide kroz `TenantContext` + RLS varijablu u transakciji; lokacija se traži tenant-scoped
  upitom, pa se tuđa lokacija ne može podmetnuti.

### Model podataka
Migracija `0001_01_01_000060_create_business_presets`: `preset_key` na `services`, `resources`,
`message_templates`, `service_packages`, `client_tags`; tabele `preset_flags` (globalna),
`custom_presets`, `preset_applications`, `preset_forms` (RLS `tenant_isolation`). `db/schema.sql`
ažuriran zajedno sa migracijom.

### Audit događaj
`presets.applied` (preset, broj kreiranih po sekciji, broj preskočenih), `presets.custom_saved`,
`presets.custom_duplicated`, `presets.custom_imported`, `presets.custom_deleted`,
`presets.flag_changed` (platforma). Kontekst nikad ne sadrži tekstove klijenata.

### Acceptance test
`tests/Feature/Presets/*`: validnost svakog presta na 7 jezika, paritet prevoda, idempotentna
primjena, poštovanje plana (Free/Start vs Pro), tenant izolacija (uključujući podmetnutu lokaciju i
vlastite presetove), rollback pri grešci, izvoz/uvoz, UI stranice, signup korak.

### Plan migracije
Samo aditivno (nove kolone `NULL`, nove tabele); `down()` uklanja sve. Postojeći biznisi ostaju
netaknuti; presetovi se primjenjuju samo na zahtjev.

## Van dosega
Pasivne faze usluge, grupni termini, rezervacija dva resursa istovremeno, upload referentnih slika,
višesesijski dizajn, sezonske ponude i strukturirano praćenje napretka (vidi `requires`), povezivanje
obrazaca iz `preset_forms` sa javnim `PatientIntakeForm`, korištenje terminologije (klijent/pacijent)
u cijelom UI-ju, kreiranje poklon bonova iz presta.
