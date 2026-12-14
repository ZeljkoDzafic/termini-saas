# Pravne stranice: šta je gdje, šta čeka advokata, kako uključiti LEGAL_REVIEWED

> Preporuka za ljudski pregled, ne pravni savjet i ne konačan zaključak. Tekstovi su NACRT. Struktura i inventar obrade slijede `/PRAVNI-PAKET-2026-12.md` (odjeljci 4 do 8). Ništa ovdje nije pregledao advokat.

## 1. Šta je gdje

| Stranica | URL (isti u svih šest proizvoda) | Šta prikazuje |
|---|---|---|
| Uslovi korištenja | `/uslovi-koristenja` | tekst iz `platform/lang/*/legal.php` (`pages.terms`): klijenti i biznisi |
| Politika privatnosti | `/politika-privatnosti` | tekst + tabela obrade (`inventory.rows`) + podobrađivači generisani iz konfiguracije |
| Politika kolačića | `/politika-kolacica` | tabela generisana iz stvarno korištenih kolačića (`App\Support\Legal\Cookies`) |
| Obrada podataka (DPA) | `/obrada-podataka` | NOVO: javna obavijest o ulozi obrađivača, mjere, podobrađivači (nije potpisan ugovor; DPA ranije nije postojao) |
| Pravne informacije | `/pravne-informacije` | podaci o izdavaocu iz `LEGAL_COMPANY_*` |
| Zahtjev za podatke | `/zahtjev-podataka` | uputa (brisanje naloga `/brisanje-naloga`, izvoz u portalu) + e-mail forma na `LEGAL_PRIVACY_EMAIL` |

Stare rute `/uslovi`, `/privatnost`, `/kolacici`, `/impressum` preusmjeravaju 301 na nove. Imena ruta: `legal.terms|privacy|cookies|dpa|imprint|request`.

Kod: `config/legal.php` (podaci firme su zadržani, dodano `reviewed`, `version`...), `App\Support\Legal\{LegalPages,Subprocessors,Cookies}`, `App\Http\Controllers\Public\LegalPageController`, komponente `<x-legal.document>` i `<x-legal.links>`, view `public/legal/show.blade.php`, testovi `tests/Feature/Public/LegalPagesTest.php`. Raniji statični Blade tekstovi (`public/legal/{uslovi,privatnost,kolacici,impressum}`) i `x-legal.draft-banner` su zamijenjeni; njihov sadržaj je prenesen u `lang/sr/legal.php` (dopunjen činjenicama iz koda).

Linkovi: podnožje javnog layouta (`x-layouts.public`), forme za zakazivanje i upitnik (link na politiku privatnosti), registracija klijenta (`/klijent/registracija`) i biznisa (`/registracija-biznisa`) sa obaveznom kvačicom.

## 2. Jezici

`sr` (kanonski, latinica, "termin"), `bs`, `hr`, `en`, `sr-Cyrl`. Samo `sr` je pisan ručno. `en` je strojni prijevod; `bs`, `hr` i `sr-Cyrl` su izvedeni (zamjena riječi, transliteracija) i **nisu jezički pregledani**; svaki fajl nosi komentar "STROJNI PRIJEVOD". `sl` i `mk` nemaju `legal.php`: Laravel pada na `fallback_locale=en`, pa korisnik vidi engleski tekst (odluka: ne izmišljati prijevode). Test provjerava da svih pet generisanih lokala ima iste ključeve.

## 3. Zastavica LEGAL_REVIEWED

`config('legal.reviewed')` / `LEGAL_REVIEWED` (zadano `false`).

- `false`: svaka pravna stranica prikazuje baner "Nacrt dokumenta, nije pravno pregledan" i `noindex`; stranice nisu u `/sitemap.xml`; u produkciji oba admin panela (`/practice`, `/platform`) prikazuju upozorenje na vrhu sadržaja (`PanelDesign`).
- `true`: baner, noindex i upozorenje nestaju; stranice ulaze u sitemap.
- Oznaka `[ČEKA PRAVNI PREGLED]` u tekstu ne zavisi od zastavice: uklanja se ručno iz `lang/*/legal.php` tek kad advokat potvrdi klauzulu.

Uključivanje: tek poslije PISANOG odobrenja advokata postaviti `LEGAL_REVIEWED=true`, ukloniti potvrđene oznake, osvježiti prevode i `config('legal.version')`.

## 4. Podaci o izdavaocu

`LEGAL_COMPANY_NAME`, `_LEGAL_NAME`, `_ADDRESS`, `_COUNTRY`, `_TAX_ID` (JIB), `_EMAIL`, `_PHONE`, `LEGAL_PRIVACY_EMAIL` (zadano na e-poštu firme). Zadane vrijednosti (Technetis s.p.) već su bile u `config/legal.php` i nisu mijenjane; vlasnik ih potvrđuje prije objave `[PROVJERA]`. Prazno polje se prikazuje kao `[POPUNITI]`.

## 5. Sadržaj iz konfiguracije

- **Podobrađivači** (`Subprocessors::active()`): hosting (`LEGAL_HOSTING_PROVIDERS`, zadano Hetzner i Cloudflare prema `docs/DEPLOY-COOLIFY-nadjitermin.md`), e-pošta prema `MAIL_MAILER` (brevo/mailgun/sendgrid/mailchimp samo uz ključ; `smtp` prepoznaje host, `mailpit`/`log`/`array` se ne navode), Telegram/Viber/WhatsApp samo ako je flag uključen i postoje ključevi (`config/notifications.php`), Infobip (`SMS_ENABLED` + `SMS_DRIVER=infobip` + ključ), Firebase (`MOBILE_PUSH_ENABLED`), Monri/Skrill (`*_ENABLED` + tajna), Anthropic (`ANTHROPIC_API_KEY`, AI pomoć u panelu), Sentry (`SENTRY_DSN`), Google Calendar (`CALENDAR_SYNC_GOOGLE_ENABLED`), fiskalni organi (jurisdikcija uključena). Jitsi/Zoom/Meet se ne navode kao podobrađivači jer platforma čuva samo link (navedeno u tekstu privatnosti).
- **Kolačići**: sesija (`session.cookie`, rok iz `session.lifetime`), `XSRF-TOKEN`, izbor jezika (u sesiji). Nema analitike ni marketinga, nema banera. Service worker (`public/sw.js`) namjerno ništa ne kešira. Ako se uvede neesencijalan kolačić, treba dodati baner i evidenciju saglasnosti.
- **Rokovi**: samo oni iz koda (`privacy.deletion_grace_days`, `privacy.deletion_confirm_minutes`, `notifications.opt_in.token_ttl_minutes`). Ostalo: "prema propisima [ČEKA PRAVNI PREGLED]". `config/retention.php` ima samo zastavicu `apply`, bez rokova.

## 6. Pristanak pri registraciji (consent log)

Repo već ima obaveznu kvačicu `terms` u `PatientSignup` i `PracticeSignup` i već bilježi `terms_accepted_at` (šifrovani payload u `pending_signups`, zatim audit događaj `signup.*_completed`). Dodano je samo `terms_version` (`config('legal.version')`) u isti payload i audit kontekst; nova tabela nije potrebna (audit je append-only sa RLS-om). Saglasnosti za dijeljenje podataka (`consent_grants`), upitnik (`intake_consents`, sa `consent_version`) i marketing (`marketing_consents`, sa `notice_version`) već postoje i nisu dupirane.

## 7. Zahtjevi ispitanika

Repo nema tabelu `data_requests`. Postoje tok brisanja naloga `/brisanje-naloga` (potvrda linkom, odgoda `ACCOUNT_DELETION_GRACE_DAYS`), izvoz podataka klijenta u portalu i izvoz podataka biznisa u panelu (`DataPrivacy`). `/zahtjev-podataka` ih navodi, a ostale zahtjeve šalje e-poštom na `LEGAL_PRIVACY_EMAIL` (bez upisa u bazu). Bez adrese forma se ne prikazuje.

## 8. Imenik

U NađiTermin nema "nepreuzetih" profila: javni profil nastaje tek kad biznis sam uključi `public_listed` (nema uvoza ni kreiranja profila bez biznisa). Postupak ispravke/uklanjanja za treća lica je e-mail ili obraćanje biznisu; rok je interna pretpostavka (`LEGAL_REQUEST_RESPONSE_DAYS=30`). Recenzije: vezane za završen termin, status pending/published/rejected/removed.

## 9. Šta čeka advokata (sažetak; potpun spisak su oznake `[ČEKA PRAVNI PREGLED]` u tekstu)

1. Zakon o zaštiti ličnih podataka BiH "Sl. glasnik BiH" 12/25 naveden samo kao pretpostavka `[PROVJERA]` (stupanje na snagu, prestanak starog zakona, entitetski propisi).
2. Razdvajanje uslova za zdravstvene i nezdravstvene biznise; uloge (rukovalac/obrađivač) za portal i imenik.
3. Upitnik prije posjete: izričita saglasnost i posebne kategorije (zdravlje); rok čuvanja.
4. Depoziti, paketi, vaučeri: potrošačka prava (odustanak, povrat), fiskalni avans, računovodstveni rok.
5. Recenzije: pravila javnog sadržaja, prikaz autora, uklanjanje.
6. Rokovi čuvanja evidencije biznisa i audit zapisa (nisu definisani u kodu).
7. Maloljetni korisnici i saglasnost roditelja.
8. Mehanizam prenosa u SAD i potvrda lokacija svih podobrađivača (`[PROVJERA lokacije]`).
9. DPA (potpisan ugovor, mjere, revizija, odgovornost, mjerodavno pravo), DPO, predstavnik u EU, obavještavanje o povredi (72 h kao pretpostavka).
10. Jezičke verzije bs/hr/sr-Cyrl/en (strojni prijevod); sl/mk nisu prevedeni.
