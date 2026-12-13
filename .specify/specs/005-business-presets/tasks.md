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
- [x] O01 `preset_forms` (obrazac `intake`) pokreće javnu samoprijavu (`IntakeFormService`); zdravstvena polja samo uz saglasnost.
- [x] O02 Terminologija klijent/pacijent: labele panela i poruke na 7 jezika govore "klijent"; varijanta "pacijent" ostaje samo kao izbor termina u `lang/*/terms.php` (`ClientTerm`) za zdravstvene presete (2026-12-12, grana feat/final-wave).
- [x] O03 (ADR `T-0001`) `supported_capabilities` sada sadrži `passive_phases` i `group_sessions` (uz `restaurant_tables`): preset `salon` ima pasivne faze (`phases`: boja, pramenovi, balayage, keratin, tretman, farbanje trepavica/obrva; zbir faza = trajanje) a `fitness` kapacitet grupnog časa (`group_capacity`). `multi_resource_booking` ostaje NEPODRŽAN dok proizvod ne potvrdi značenje stavki (soba za dvoje, ODLUKA); upload referenci nije u jezgru.
- [ ] O04 Pregled prevoda od izvornih govornika (hr, sl, mk); vizuelni pregled kartica i stranice (headless snimci javne stranice i panela u `marketing/screenshots/`; ostaje pregled prevoda od izvornih govornika, ČOVJEK).
- [x] O05 Predlošci poklon bonova iz `vouchers` (`voucher_templates`, sekcija `vouchers`, izbor predloška pri izdavanju).
- [x] O06 Filter djelatnosti u imeniku (`organizations.activity_keys` iz primijenjenih vgrađenih preseta, 000091).
- [x] O07 Boja usluge u kalendaru (`services.color`, 000092).
- [x] O08 Potpisan link na formu prvog dolaska (`preset_forms` obrazac `intake`) na potvrdi online zakazivanja.
- [~] O09 OG slika po jeziku: kod (`OgImage`) gotov, slike `og-nadjitermin-<jezik>.png` su dizajnerski asset.

