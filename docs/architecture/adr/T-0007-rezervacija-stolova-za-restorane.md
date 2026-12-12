# T-0007: Rezervacija stolova za restorane

Status: prijedlog (2026-12-12), za ljudski pregled; nije definitivna odluka. Veže se na spec 006, ADR T-0001 (resursi, grupni termini) i spec 005 (preseti).

## Kontekst

Restorani i kafići ne prodaju "uslugu pružaoca" nego mjesto za sto za N gostiju u prozoru vremena. Jezgro već ima: rezervaciju resursa sa `EXCLUDE USING gist`
(`appointment_resources`), životni ciklus termina (potvrđen, stigao, u toku, završen, otkazan, no-show), depozit, podsjetnike sa kanalima i pristancima i presete.
Cilj je proširiti, ne duplirati (Ustav §5: bez dvostrukog bookinga).

## Odluka

- **D1** Rezervacija stola je red u `appointments` (bez pruzaoca i usluge, izvor `table_online|table_staff|table_walk_in`) + red u `table_reservations` (broj gostiju, smjena,
  povod, napomena i e-mail sifrovani, kanal, vremena dolaska/sjedanja). Status, otkaz, no-show, depozit i podsjetnici idu postojećim servisima.
- **D2** Sto je red u `dining_tables` vezan za red u `resources` (`resource_type = 'table'`). Dodjela je red u `appointment_resources`, pa dvostruku dodjelu brani isti
  `EXCLUDE` kao za stolice i sobe. Stolovi se ne prikazuju u općem popisu resursa.
- **D3** Smjene su po danu u sedmici (ISO 1-7) i ne prelaze ponoć (`starts_at <= last_seating_at <= ends_at`); boravak može preći `ends_at`. Mogući kasniji korak: smjena preko ponoći.
- **D4** Dodjela: jedan sto (`min <= gostiju <= max`) sa najmanjim viškom mjesta; D5 inače kombinacija SUSJEDNIH stolova iste zone (parovi u `table_adjacencies`), samo minimalna
  (izbacivanjem bilo kojeg stola društvo više ne staje), najviše `max_combined_tables`; D6 `capacity_min` se poštuje striktno (nema popunjavanja ispod minimuma).
- **D7** Online kanal traži mrežu smjene, najavu, horizont i kapacitet smjene; osoblje smije izvan mreže (ručni unos) a walk-in bilo kada, uz iste provjere zauzeća stola.
- **D8** Gost bez naloga dobija NOVI `patient_identities` red po rezervaciji (kao postojeći gost-zahtjev); nema deduplikacije po telefonu (kontakt je šifrovan), pa no-show
  historija gosta bez naloga ne postoji dok osoblje ne spoji karton. Prijavljen klijent koristi svoj identitet i provjeru blokade online zakazivanja.
- **D9** `auto_confirm` (zadano uključeno): isključen = status `requested`, sto je zadržan dok osoblje ne potvrdi.
- **D10** Depozit po osobi za društva od `deposit_min_party`, iza flaga `deposit_enabled`, preko postojećeg `DepositService` (plan sa depozitom i platni provajder; bez njih se
  depozit NE traži, fail-closed). Termin je `held` do uplate ili isteka roka; kasno otkazivanje ili no-show zadržava depozit po pravilu lokacije (`patient_cancel_notice_hours`).
- **D11** Obavijesti: e-mail je zadani kanal (potvrda, podsjetnik, lista čekanja), neutralan tekst bez napomene i kontakta; SMS i OTT kanali idu postojećim podsjetnicima samo uz
  dokaziv opt-in (PatientChannelIdentityDirectory).
- **D12** Lista čekanja (`table_waitlist_entries`): pri otkazu ili no-show prvi po redu čije se potrebe mogu zadovoljiti dobija obavijest sa linkom; rezervacija se NE pravi automatski.
- **D13** Overbooking (zadano isključen): kad nema stola, a zbir gostiju u prozoru + novi <= kapacitet mjesta x (100 + procenat)/100, rezervacija se prima bez stola (`overbooked`)
  i osoblje dodjeljuje sto naknadno. Kapacitet smjene (`max_covers`) važi samo za online.
- **D14** Izvještaj: gosti bez otkazanih i no-show; popunjenost = gosti / (mjesta x smjena); no-show stopa = no-show / rezervacije sa poznatim ishodom; walk-in se ne računa.
- **D15** Van dosega: fiskalizacija, porezi, napojnica, narudžbe, plan sale kao crtež (koordinate `grid_x/grid_y` postoje u modelu, ali panel prikazuje karte po zonama).
- **D16** Preset `restaurant` (kategorije: restoran, kafić, pekara/bar) kreira primjer zona, stolova, smjena i trajanja boravka; capability `restaurant_tables` je u `supported_capabilities`.
- **D17** Upis rezervacije uzima `pg_advisory_xact_lock` po (lokacija, lokalni dan) i ponovo računa dodjelu u transakciji (kapacitet smjene i overbooking nisu pokriveni EXCLUDE-om);
  EXCLUDE je zadnja garancija, pokušaj se ponavlja do 3 puta.

## Posljedice i rizici

- Rezervacije stolova su vidljive u općim popisima termina (bez usluge i pruzaoca). Izvještaji naplate ih ne broje kao usluge; to je namjerno.
- Procjene su iz čitanja koda i testova na PostgreSQL 17 lokalno, ne iz mjerenja u produkciji; performanse enumeracije kombinacija su ograničene (3000 podskupova).
- Lokalizovani tekstovi (hr, sl, mk) nisu pregledani od izvornih govornika.

## Dopuna 2026-12-12 (grana feat/final-wave)

- **D3 (dopuna)** Smjena smije preći ponoć (`ends_at < starts_at`, npr. 20:00-03:00); zadnje sjedanje je tada uveče ili poslije ponoći (`TableShift::window`, migracija 000301). Rezervacija u 00:30 pripada večeri od prethodnog dana (smjena, kapacitet po smjeni). Izvještaj popunjenosti i dalje broji rezervaciju po lokalnom danu početka.
- **D8 (dopuna)** Spajanje gostiju po telefonu ili e-mailu postoji kao OPCIJA iza flaga `table_settings.guest_matching_enabled` (zadano isključeno, migracija 000302). Online gost se povezuje sa ranijim posjetama samo uz izričit pristanak (kućica na formi, `link_history` u API-ju); osoblje unosi gosta u vlastitu evidenciju. Kontakt ostaje šifrovan; čuva se samo slijepi indeks po biznisu (`table_guest_keys`, HMAC zadnjih 8 cifara telefona odnosno e-mail adrese, RLS). Identitet vezan za korisnički nalog se nikad ne spaja ovim putem. Spojen gost nasljeđuje historiju nedolazaka i blokadu online zakazivanja (`ClientBookingGuard`). Anonimizacija naloga briše ključeve. Pravni tekst pristanka NIJE potvrđen (advokat).
- **Crtež sale** Koordinate stolova (`grid_x/grid_y`, mreža 0-100 po osi) uređuju se prevlačenjem u postavkama sale (i brojevima u listi stolova); pregled sale crta plan po koordinatama, a stolovi bez koordinata ostaju u listi.

