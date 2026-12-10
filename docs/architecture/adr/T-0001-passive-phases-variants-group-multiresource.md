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
