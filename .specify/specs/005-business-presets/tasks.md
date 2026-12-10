# Tasks — Spec 005 Konfigurabilni presetovi djelatnosti

Status: `[ ]` todo, `[~]` u toku, `[x]` gotovo, `[!]` blokirano.

## Podaci i domen
- [x] P01 Migracija 000060 (preset_key, preset_flags, custom_presets, preset_applications, preset_forms + RLS) i `db/schema.sql`.
- [x] P02 Modeli CustomPreset, PresetApplication, PresetForm, PresetFlag; `preset_key` u `$fillable`.
- [x] P03 PresetResolver, PresetValidator, PresetRegistry, PresetPricing, PresetArr.
- [x] P04 PresetApplier (plan/apply, idempotencija, plan, tenant, audit, rollback).
- [x] P05 CustomPresetService (capture, duplicate, export, import, delete).

## Katalog
- [x] K01 salon (frizer + barber + lice + tijelo + trepavice/obrve), nails.
- [x] K02 physio, massage_spa, tattoo (dublja razrada, `requires`).
- [x] K03 fitness, pet_grooming, tutor, general.
- [x] K04 Prevodi na 7 jezika (`lang/*/presets.php`).

## UI
- [x] U01 Korak "Odaberi djelatnost" u `PracticeSignup` + primjena u `SignupService`.
- [x] U02 Practice stranica `Presetovi`.
- [x] U03 Platform resurs `PresetResource` (prekidač po presetu).

## Testovi i dokumentacija
- [x] T01 PresetCatalogTest (validnost na 7 jezika, paritet, zdravstvena polja, depozit).
- [x] T02 PresetApplierTest (dry-run, idempotencija, plan, izolacija, rollback, audit, valuta).
- [x] T03 CustomPresetTest, PresetSignupTest, PresetPanelsTest.
- [x] D01 Ova specifikacija i `docs/product/PRESETS.md`.

## Otvoreno (sljedeće)
- [ ] O01 Povezati `preset_forms` sa javnim `PatientIntakeForm` / klijentskim poljima.
- [ ] O02 Primijeniti terminologiju (`PresetHistory::terminology()`) u labelama panela.
- [ ] O03 Pasivne faze (T-04), grupni termini, rezervacija dva resursa, upload referenci: kad uđu u jezgro, dodati u `supported_capabilities`.
- [ ] O04 Pregled prevoda od izvornih govornika (hr, sl, mk); vizuelni pregled kartica i stranice (nije snimljen headless screenshot).
- [ ] O05 Kreiranje poklon bonova iz `vouchers` prijedloga (trenutno samo savjet u pregledu).
