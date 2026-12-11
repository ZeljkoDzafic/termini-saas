# Play listing checklist: NađiTermin Biznis

Napomena: sve ispod su radni prijedlozi za provjeru. Odgovore u Play Console (posebno Data safety)
i svaki tekst koji ima pravno znacenje mora potvrditi ovlasteni covjek prije slanja. Ovaj dokument
nije pravni savjet.

## Osnovno

- [ ] Ime aplikacije: NađiTermin Biznis
- [ ] applicationId: `app.termini.business` (ne mijenja se poslije prvog uploada)
- [ ] Upload-key / Play App Signing odlucen; `android/key.properties` i keystore cuvani van repoa
- [ ] versionCode (`+BUILD` u pubspec.yaml) strogo veci od svakog ranijeg uploada
- [ ] `flutter build appbundle --release --dart-define=API_BASE_URL=https://<produkcijski-server>`
- [ ] Release build testiran rucno (prijava, raspored, potvrda/otkaz, blokade, odjava)

## Tekstovi (bs, glavni jezik)

- [ ] Kratki opis (do 80 znakova), prijedlog: "Raspored, termini i blokade vremena za vas biznis."
- [ ] Puni opis (do 4000 znakova): prijava osobe iz biznisa, dnevni raspored po lokaciji, potvrda i
      otkaz termina, kratki pregled klijenata, blokade vremena. Bez neprovjerenih tvrdnji
      (certifikati, sigurnosne garancije, medicinske/pravne tvrdnje).
- [ ] Prijevodi opisa (en, sr, hr, sl, mk) ako se objavljuju lokalizovani listinzi

## Grafika

- [ ] Ikona aplikacije 512x512 PNG (32-bit, do 1 MB) + adaptive launcher ikone u projektu
- [ ] Feature graphic 1024x500 PNG/JPG
- [ ] Screenshot telefona: min. 2, max. 8 (16:9 ili 9:16, strana 320-3840 px); preporuka: raspored,
      detalj termina, klijenti, blokade (svijetla i tamna tema po izboru)
- [ ] Bez stvarnih podataka klijenata na screenshotovima (koristiti izmisljene)

## Privatnost i politike

- [ ] Privacy policy URL: `https://<PLACEHOLDER-privacy-url>` (treba objaviti i potvrditi)
- [ ] Kontakt e-mail za podrsku: `<PLACEHOLDER>`
- [ ] Kategorija: Business / Productivity (potvrditi)
- [ ] Content rating upitnik (IARC) popunjen
- [ ] Target audience: odrasli (nije za djecu)
- [ ] Pristup za review: testni nalog osoblja (podaci se unose u Play Console, ne u repo)

## Data safety (NEPROVJERENO, potvrđuje čovjek)

Cinjenice iz koda koje treba uzeti u obzir pri popunjavanju (provjeriti protiv stvarnog stanja):
- Aplikacija salje e-mail i lozinku serveru pri prijavi; token sesije se cuva lokalno u
  Android Keystore / iOS Keychain (flutter_secure_storage).
- Aplikacija prikazuje podatke klijenata (ime, broj kartona, sazete napomene) i termine koje
  server vrati; ne cuva ih trajno na uredjaju (nema lokalne baze).
- Sav saobracaj ide preko HTTPS-a (cleartext zabranjen).
- Nema analitike, reklama, push obavijesti (iskljuceno), kamere ni lokacije u ovoj verziji.
- Backup na cloud je iskljucen (`allowBackup=false`).

Predlozak odgovora za pregled (svaki redak potvrditi):
- [ ] Prikuplja li app podatke: da (podaci racuna i podaci o klijentima koje prikazuje)
- [ ] Dijeli li podatke s trecim stranama: ne (potvrditi; ovisi o serveru i infrastrukturi)
- [ ] Sifrovanje u prijenosu: da (HTTPS)
- [ ] Mogucnost zahtjeva za brisanje podataka: u aplikaciji (Racun > Obrisi racun, `/api/staff/account/deletion`, grace period, otkazivo) i na webu (`/brisanje-naloga`); URL za Data safety potvrditi
- [ ] Kategorije: Personal info (ime, e-mail), App activity (radnje potvrde/otkaza) - potvrditi

## Android zahtjevi (kod gotov, build NEPROVJEREN)

- [x] `compileSdk = 36` i `targetSdk = 36` eksplicitno u `android/app/build.gradle.kts` (Play: Android 16 od 2026-08-31)
- [x] 16 KB page size: `jniLibs.useLegacyPackaging = false` (AGP 9 poravnava nekomprimirane .so na 16 KB); nema vlastitog native koda
- [ ] Provjeriti na stvarnom buildu: `flutter build appbundle` i `zipalign -c -P 16 -v 4 app.apk` / Play Console pre-launch izvjestaj (traži Android SDK 36, ovdje nije pokrenuto)
- [x] Brisanje naloga unutar aplikacije (ekran Racun)

## Prije svake nove verzije

- [ ] Ako se ukljuci push: azurirati Data safety (identifikatori uredjaja) i dodati Firebase
- [ ] Ako se doda nova permisija u AndroidManifest.xml: obrazloziti i azurirati listing
