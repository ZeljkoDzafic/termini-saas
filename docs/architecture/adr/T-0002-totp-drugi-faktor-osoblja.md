# T-0002 — TOTP kao drugi faktor osoblja (port iz dental-saas ADR-0020)

## Status

Predloženo (preporuka za ljudski pregled, nije definitivna odluka)

## Datum

2026-12-10

## Kontekst

Osoblje se već prijavljuje uz kod na e-mail (`STAFF_MFA_REQUIRED`, migracija 000038). E-mail kod je slabiji
faktor (ovisi o sigurnosti poštanskog sandučeta). Filament 4 ima gotov `AppAuthentication` provider (TOTP, QR,
recovery kodovi, ograničenje pokušaja); za crtanje QR koda treba paket `bacon/bacon-qr-code`
(`pragmarx/google2fa` je već Filamentova zavisnost). Isti dizajn je u dental-saas (ADR-0020, PR #34).

## Odluka

- Oba panela nude `AppAuthentication` uz `EmailAuthentication`; korisnik bira na profilu.
- Nova zavisnost: `bacon/bacon-qr-code` `^3.1` (isključivo QR; ADR je tu jer je stack zaključan), uz tranzitivni
  `dasprid/enum`. Licence i održavanje provjeriti pri pregledu.
- Kolone `users.app_authentication_secret` i `users.app_authentication_recovery_codes` (migracija 000082), obje
  aplikativno šifrovane (`encrypted` cast); recovery kodovi su dodatno heshirani i jednokratni.
- Audit: `user.totp_enabled`, `user.totp_disabled`, `user.totp_recovery_codes_issued`, `user.totp_recovery_code_used`,
  `user.mfa_policy_changed` (izvršilac i prethodni režim). Tajna i kodovi nikad u audit ni log.
- Ograničenje pokušaja: Filamentovo (5 pokušaja po korisniku u `MultiFactorChallenge`).
- `auth.owner_totp_required` (`STAFF_OWNER_TOTP_REQUIRED`, podrazumijevano `false`): vlasnik biznisa (`owner_admin`)
  bez TOTP-a se u panelu biznisa vodi na profil (`RequireOwnerTotp`). Uključenje je odluka vlasnika proizvoda.
- Korisnik koji je sam uključio e-mail kod ili TOTP ne može zaobići drugi faktor klijentskom web prijavom ni
  mobilnim tokenom (`User::requiresLoginOtp()`); izričit izuzetak administratora (`mfa_exempt`) ostaje jači.
- Korisnik sa TOTP-om i dalje prolazi e-mail OTP na putevima van panela; TOTP tamo nije prihvaćen, vidi `T-0005` (odgođeno, sa sigurnim dizajnom).

## Posljedice

### Dobijamo

- Jači drugi faktor bez treće strane; politika za vlasnika po konfiguraciji; trag svake promjene politike.

### Plaćamo

- Jedna nova zavisnost; gubitak telefona rješava se recovery kodovima ili `users:mfa <email> off` (CLI, audit).

## Razmatrane alternative

- Samo e-mail kod (postojeće): slabiji faktor.
- WebAuthn/passkey: veći trud, odgođeno.
