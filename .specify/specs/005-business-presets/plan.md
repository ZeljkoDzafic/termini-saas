# Plan — Spec 005 Konfigurabilni presetovi djelatnosti

## Arhitektura

```
config/presets/<ključ>.php        deklarativni preset (kodovi + brojevi, BAM)
lang/<jezik>/presets.php          tekstovi (7 jezika; sr-Cyrl = transliteracija sr)
config/business_presets.php       valute, supported_capabilities, health_allowed, signup_sections

App\Domain\Presets\
  PresetRegistry      katalog: ugrađeni (+ prekidač iz preset_flags) i vlastiti (custom_presets)
  PresetResolver      deklarativni preset -> razriješen oblik sa doslovnim tekstovima na jeziku
  PresetValidator     trajanja, bufferi, cijene, depozit, kodovi, rasporedi, paketi, poruke, oznake, obrasci, zdravstvena polja, prevodi
  PresetApplier       plan() = dry-run; apply() = transakcija + dnevnik + audit
  CustomPresetService capture iz konfiguracije, duplicate, export, import, delete
  PresetPricing       BAM -> valuta biznisa (kurs i korak zaokruživanja iz config)
  PresetHistory       dnevnik primjena i aktivna terminologija
  PresetArr           tipizirani pristup razriješenom nizu (PHPStan max)
```

Tok primjene: `PresetRegistry::resolved()` -> `PresetValidator::validate()` -> plan (čita stanje u
tenant kontekstu, bez upisa) -> izvršavanje stavki `create` redom usluge, resursi, pravila, poruke,
oznake, paketi, obrasci -> `PresetApplication` + audit. Sve u `DB::transaction` sa `TenantContext::runFor`
i RLS varijablom; izuzetak poništava sve.

Idempotencija: ključ `<preset>:<kod>` (resursi `<kod>_<n>`); postojeći se prijavljuje kao `exists` i
nikad se ne prepisuje. Pravila lokacije (rok najave, horizont...) primjenjuju se jednom po presetu;
radno vrijeme samo ako lokacija nema nijedan red.

Plan: `EntitlementService::plan()` + `PlanFeature::Deposits/Packages`. Preskakanje nosi razlog
(`plan_feature`, `requires_core`, `no_location`, `name_taken`, `service_missing`, `already_applied`, `has_hours`).

## UI

- Samoprijava (`PracticeSignup`): kartice "Odaberi djelatnost"; izbor ide šifrovan u payload
  (`PendingSignup`), `SignupService::createPractice` ga primjenjuje po potvrdi e-pošte u savepointu
  (greška u presetu ne ruši registraciju).
- Practice panel: stranica `Presetovi` (grupa Biznis, samo vlasnik): kartice, sekcije, podgrupe, pregled, primjena,
  moji presetovi (sačuvaj, dupliraj, izvezi, uvezi, obriši).
- Platform panel: `PresetResource` (lista presetova, uključi/isključi sa potvrdom i auditom).

## Rizici

| Rizik | Ublažavanje |
| --- | --- |
| Okvirne cijene se shvate kao preporuka | napomena u pregledu, checklist "pregledajte cijene", cijene označene okvirnim |
| Preset zaobilazi plan | primjena prolazi EntitlementService; testovi Free/Start/Pro |
| Tuđi podaci kroz lokaciju/vlastiti preset | tenant-scoped upiti + RLS; testovi izolacije |
| Prevodi mašinski sastavljeni | test pariteta + validator; potreban pregled izvornog govornika |
| Zdravstvena polja | samo tri preseta, opciona, uz saglasnost, validator |
