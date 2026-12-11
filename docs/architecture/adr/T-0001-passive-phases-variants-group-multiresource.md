# T-0001: Pasivne faze, varijante usluga, grupni termini i resursi za dvoje

Status: prijedlog (2026-12-10), za ljudski pregled; nije definitivna odluka. Odnosi se na spec 004 X24, spec 005 O03,
spec 003 T-04 i capability kodove `passive_phases`, `multi_resource_booking`, `group_sessions`.

## Kontekst

Presetovi (frizer/farbanje, masaža za dvoje, grupni treninzi) traže mogućnosti koje booking jezgro nema. Booking
transakcija (`BookingService::confirmAppointment`) je kritična (Ustav §5): ponovna provjera dostupnosti unutar
transakcije, zatim `EXCLUDE USING gist` na `provider_busy_intervals` i `appointment_resources`. Isti skup
"sposobnosti" (`required_capabilities` + implicitno `chair`) računa se na četiri mjesta: `AvailabilityEngine` (skupovi
intervala, presjek po sposobnosti), `HoldService`, `BookingService` i `RescheduleService`.

## Šta već radi

- Više RAZLIČITIH resursa po terminu (npr. soba + oprema): `services.required_capabilities` rezerviše po jedan resurs
  za svaku sposobnost u istoj transakciji. Ovo pokriva "dva različita resursa", ali NE "dva resursa iste vrste".
- Varijante usluge sa različitim trajanjem/cijenom danas se modeluju kao zasebne usluge (grupa u presetu).
- Buffer prije/poslije (`buffer_before_min`, `buffer_after_min`) pokriva pripremu/čišćenje, ne pasivnu fazu.

## Odluka (predloženi redoslijed, bez izmjene booking transakcije u ovoj fazi)

1. **Varijante (D02)**: ostaju zasebne usluge; "upitnik" je opcioni skup polja (preset forma) koji se vezuje za
   uslugu i čuva uz zahtjev. Ne mijenja dostupnost, pa je bezbjedno. Nije implementirano u ovoj fazi (nema
   tabele za vezu usluga-upitnik); preporuka je prvi korak jer ne dira transakciju.
2. **Resursi za dvoje (iste vrste, `multi_resource_booking`)**: `services.resource_quantity smallint DEFAULT 1`
   (po sposobnosti). Rezervacija uzima N različitih resursa; exclusion constraint već štiti svaki posebno.
   RIZIK: `AvailabilityEngine` radi sa skupovima intervala po sposobnosti (da/ne), ne sa brojanjem, pa bi ponudio
   slotove u kojima je slobodan samo jedan resurs i potvrda bi tek tada pala (`SlotNoLongerAvailable`). Potrebno je
   brojanje preklapanja (sweep po intervalima) u engine-u, plus ista izmjena u HoldService/RescheduleService.
   Zahtijeva jak model i zaseban PR sa testovima trke.
3. **Pasivne faze (D01, `passive_phases`)**: `service_phases(service_id, position, kind active|passive, duration_min)`.
   Osoblje je zauzeto samo u aktivnim fazama (više `provider_busy_intervals` po terminu; constraint ostaje
   ispravan jer se intervali istog termina ne preklapaju), a resurs je zauzet cijelo trajanje. RIZIK: provjera
   dostupnosti osoblja mora ići po segmentima, `blockedWindowFor` (buffer) i prikaz u kalendaru se mijenjaju.
4. **Grupni termini (`group_sessions`)**: termin dobija `capacity`, a rezervacije su zasebni redovi (polaznici)
   nad jednim terminom-sesijom; osoblje i resurs se rezervišu jednom po sesiji, ne po polazniku. Mijenja model
   (`appointments` je 1:1 sa klijentom), limite, podsjetnike, račune i depozit. Najveća izmjena, zadnja.

## Posljedice

- `business_presets.supported_capabilities` ostaje prazan; stavke sa `requires` se i dalje preskaču uz jasnu poruku.
  Kad stavka 2/3/4 uđe u jezgro, dodaje se odgovarajući kod i preset stavke se uključuju bez izmjene presetova.
- Svaka od stavki 2-4 mora imati: exclusion/trka test sa dva istovremena zahtjeva, tenant-isolation fixture za nove
  tenant tabele i migraciju sa `db/schema.sql`.
- Ograničenje ovog dokumenta: procjena rizika je iz čitanja koda, ne iz mjerenja; treba je provjeriti pri implementaciji.

## Dopuna 2026-12-10 (grana `feature/close-code-tasks`)

Ovo je preporuka za ljudski pregled; procjene su iz čitanja koda i jednog implementiranog koraka, ne iz mjerenja u produkciji.

### Implementirano: korak 2 (resursi iste vrste za više osoba)

- `services.resource_quantity smallint NOT NULL DEFAULT 1 CHECK (1..10)` (migracija 000093); 1 je dosadašnje ponašanje. Odnosi se na primarni
  resurs (`chair`); ostale `required_capabilities` ostaju po jedan resurs.
- `ResourceAvailabilityResolver::atLeastAvailableForCapability()`: vrijeme u kojem je slobodno bar N različitih resursa (pokrivenost u najmanje
  k skupova nad `IntervalSet`, bez kombinatorike), pa engine ne nudi slot sa samo jednim od dva potrebna resursa (rizik opisan gore).
- `ResourceReserver::pick()` je zajedničko mjesto izbora resursa za `BookingService`, `HoldService` i `RescheduleService` (ranije tri kopije petlje).
  Bira deterministički (po id-u) unutar booking transakcije; `EXCLUDE USING gist` na `appointment_resources` je i dalje jedina garancija, rezervacija
  je sve-ili-ništa (greška poništava i prvi resurs). Deadlock (SQLSTATE 40P01) se tretira kao "termin više nije dostupan".
- Testovi: `MultiResourceBookingTest` (engine, potvrda, hold, pomjeranje, djelimična zauzetost) i `MultiResourceConcurrencyTest` (stvarna odvojena
  konekcija drži jedan od dva resursa; potvrda za dvoje pada iz baze i ne ostavlja ništa).
- NIJE urađeno: `multi_resource_booking` nije dodan u `business_presets.supported_capabilities`. Preset `massage_spa` (soba za dvoje) ne mora značiti "dvije
  sobe" nego i "dva terapeuta"; broj osoblja po terminu nije obuhvaćen. To je odluka proizvoda.

### Plan migracije za korake koji ostaju

Redoslijed ostaje: 1 (varijante), 3 (pasivne faze), 4 (grupni termini); svaki je zaseban PR sa race testom i tenant-isolation fixture-om.

1. **Varijante (`service_variants`)**: tabela `(id, organization_id, service_id, name, duration_min, price_amount, position, active)` bez RLS dok je javni booking
   čita bez tenant konteksta (kao `services`; upisati u `DeployCheck::SCOPE_ONLY_TABLES` sa razlogom) ili sa `public_*` politikom po uzoru na `reviews`.
   `appointments.service_variant_id` (nullable). Trajanje bira "efektivna usluga": nepersistiran klon `Service` sa varijantnim `duration_min` koji ide u
   `AvailabilityEngine::findSlots`, `PublicBookingService::offeredEnd`, `BookingService::confirm`, `HoldService::hold`, `RescheduleService` (zadnje se mijenja
   trajanje preko termina, ne usluge). Dodiruje: javni izbor varijante, cijena na računu (`PriceItem` po varijanti), kalendar (naziv), preset grupe.
   Rizik: srednji; trajanje je danas jedino u engine-u i u `end` koji prosljeđuje pozivalac.
2. **Pasivne faze**: `service_phases(service_id, position, kind active|passive, duration_min)`; termin dobija više `provider_busy_intervals` (po jedan za
   svaku aktivnu fazu), resurs je zauzet cijelo trajanje. Mijenja: `ProviderAvailabilityResolver` (provjera po segmentima), `blockedWindowFor` (buffer),
   `AvailabilityEngine` (slot = niz segmenata, ne jedan interval), prikaz u kalendaru, `RescheduleService`. Rizik: visok (booking transakcija); traži
   svojstveni test (property test nad intervalima) i race test sa dva zahtjeva na isto osoblje u pasivnoj fazi.
3. **Grupni termini**: termin-sesija sa `capacity`, polaznici kao zasebni redovi (`appointment_attendees`); osoblje i resurs se rezervišu jednom po sesiji.
   Mijenja model (`appointments` je 1:1 sa klijentom), limite, podsjetnike, račune i depozit, waitlist. Rizik: najveći; zadnje.
- Zajedničko: svaki korak dodaje svoju sposobnost u `supported_capabilities` tek kad je test zelen i kad proizvod potvrdi značenje stavki preseta.

## Dopuna 2026-12-11 (grana `feat/remaining-code-tasks`)

Ovo je preporuka za ljudski pregled; implementacija je testirana lokalno (PostgreSQL 16), ne na stagingu, a procjene rizika su iz čitanja koda.

### Implementirano: koraci 1, 3 i 4

- **Korak 1, varijante** (migracija 000095): `service_variants` (RLS `tenant_isolation`), `appointments.service_variant_id`. `EffectiveService::of()` vraća kopiju usluge u
  memoriji sa trajanjem varijante, koja ide kroz engine, hold, potvrdu i pomjeranje nepromijenjena; varijanta se pamti uz termin. Javni tok traži izbor varijante
  (usluga sa varijantama bez izbora se ne nudi); osoblje ih uređuje na formi usluge. Usluga sa fazama ne nudi varijante (trajanje dolazi iz faza). NIJE urađeno:
  parametar varijante u javnom JSON API-ju/widgetu, cijena varijante na računu (račun i dalje ide iz cjenovnika), upitnik vezan za uslugu.
- **Korak 3, pasivne faze** (000096): `service_phases` (RLS). `PhasePlan` računa skup valjanih početaka "erozijom" skupova intervala (cijeli prozor u radno vrijeme i resurse,
  svaki aktivni segment u slobodno vrijeme osoblja); slotovi na mreži od 15 min. Potvrda, hold, pomjeranje i reassign upisuju po jedan `provider_busy_interval` po aktivnom
  segmentu (bafer prije/poslije na prvom/zadnjem), a resursi ostaju zauzeti cijelo vrijeme; `EXCLUDE` constraint je nepromijenjen i i dalje jedina garancija. Prva i zadnja faza moraju
  biti aktivne. Provjera: poređenje sa brute-force po minutama (`PassivePhasesTest`). NIJE urađeno: race test sa dvije konekcije za pasivni prozor, prikaz segmenata u kalendaru
  (kalendar prikazuje cijeli termin), faze u presetima (`salon`).
- **Korak 4, grupni termini** (000097): `services.group_capacity`, `appointment_attendees` (RLS). Sesija je jedan potvrđen `appointments` red bez klijenta (osoblje i resurs se
  rezervišu jednom kroz `BookingService::confirm`); kapacitet se provjerava pod `FOR UPDATE` zaključavanjem reda sesije (`GroupSessionService`), istovremeno kreiranje iste sesije
  se rješava kroz EXCLUDE u savepointu. Javna ponuda uz slobodne slotove prikazuje postojeće sesije sa slobodnim mjestima. Prazna sesija se otkazuje. NIJE urađeno: race test kapaciteta sa dvije
  stvarne konekcije (zaključavanje je provjereno samo sekvencijalnim testovima), podsjetnici/računi/lista čekanja po polazniku, depozit za grupne termine (usluga sa depozitom ne čuva kapacitet),
  zahtjev gosta bez prijave za grupnu uslugu, prikaz polaznika u panelu.
- `business_presets.supported_capabilities` je i dalje prazan: preset stavke ne nose podatke o fazama/kapacitetu pa bi uključenje kreiralo obične usluge; to je odluka proizvoda + rad na presetima.
