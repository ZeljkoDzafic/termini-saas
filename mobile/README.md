# NađiTermin Biznis (mobilna aplikacija za vlasnike i osoblje)

Flutter aplikacija (Material 3, svijetla i tamna tema) za rad sa Laravel API-jem osoblja
(`/api/staff/*`, Sanctum). applicationId / bundle id: `app.termini.business`.

## Funkcije

- Prijava (e-mail + lozinka, drugi faktor kodom ako ga nalog trazi), token u `flutter_secure_storage`.
- Izbor organizacije (ako korisnik radi u vise njih; sve ostalo nosi `organization_id`).
- Dnevni raspored: datum, lokacija, "samo moji"; detalj termina sa potvrdom i otkazom (uz dijalog potvrde).
- Kratki pregled klijenata (pretraga po broju kartona, kako API podrzava) - samo sazetak koji API vrati.
- Blokade vremena (lista nadolazecih + dodavanje).
- Odjava (opoziv tokena na serveru + lokalno brisanje).
- Greske: 401 vraca na prijavu, 422/409 se prikazuju kao lokalizovane poruke, prazna stanja i "pokusaj ponovo".
- Jezici: bs (izvor), sr (latinica), hr, sl, mk, en kroz ARB (`lib/l10n`). sr-Cyrl nije podrzan.

## Pokretanje

```bash
flutter pub get
flutter run --dart-define=API_BASE_URL=https://vas-server.example   # bez zavrsnog /api
flutter analyze && flutter test
```

`API_BASE_URL` mora biti HTTPS (Android blokira cleartext kroz `network_security_config`).
Za lokalni razvoj kroz emulator potreban je HTTPS endpoint ili privremena debug-only konfiguracija
(ne komitovati).

Nakon izmjene ARB fajlova: `flutter gen-l10n` (generisani fajlovi u `lib/l10n/` su u repou).

## Struktura

```
lib/main.dart            ulaz (ProviderScope)
lib/src/config.dart      API_BASE_URL, pushEnabled=false
lib/src/api/             ApiException, modeli (prate kontrolere), StaffApi (dio)
lib/src/state/           Riverpod provideri (auth, organizacija, raspored, klijenti, blokade)
lib/src/core/            TokenStore (secure storage), PushService (no-op)
lib/src/ui/              ekrani
test/                    unit (API parsiranje, mock dio adapter) + widget testovi
ci/flutter-ci.yml        CI predlozak (premjestiti u /.github/workflows/mobile.yml)
```

## Push obavijesti

Iskljucene (`AppConfig.pushEnabled = false`), bez Firebase zavisnosti i bez `google-services.json`.
Postoji samo apstrakcija `PushService` (no-op) i `StaffApi.registerDevice/unregisterDevice`
(server vraca 404 dok `mobile.push_enabled` nije ukljucen). TODO za ukljucivanje je u
`lib/src/core/push_service.dart`.

## Android build i potpisivanje

- `allowBackup=false`, cleartext zabranjen, R8/minify + shrinkResources u release, minSdk 24.
- Release potpis: kopirati `android/key.properties.example` u `android/key.properties` i popuniti;
  `key.properties`, `*.jks` i `*.keystore` su u `.gitignore`. Bez njega release koristi debug kljuc
  (samo za lokalni test, NE za Play).
- Verzija se mijenja samo u `pubspec.yaml` (`version: x.y.z+BUILD`).
- `flutter build appbundle --release --dart-define=API_BASE_URL=https://...`

## Poznata ogranicenja

- Ikone aplikacije su Flutter default; potrebno je dodati vlastite (vidi PLAY-CHECKLIST.md).
- Pretraga klijenata ide samo po broju kartona jer API ne podrzava pretragu po imenu.
- iOS projekat je generisan i konfigurisan (bundle id, naziv), ali nije buildan niti testiran.
- Datum i vrijeme termina prikazuju se u zoni lokacije kako ih vraca API.
