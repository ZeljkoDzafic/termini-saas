# Google "Reserve with Google" i Instagram/Meta "Book" dugme (adapter, bez implementacije)

Status: dokumentovan adapter, 2026-12-10. Nema koda ni izmišljenih API poziva: oba kanala zahtijevaju odobrenje i
ugovor treće strane (vidi Z3 u spec 004), a tačan oblik feeda/API-ja mora doći iz dokumentacije provajdera nakon
odobrenja. Ovo je prijedlog za ljudski pregled, ne potvrđena integracija.

## Šta već postoji u jezgru (osnova za adapter)

- Javni tok rezervacije sa potpisanim/kratkim linkovima i atribucijom izvora (`booking_links`, `BookingAttribution`,
  UTM kopija na terminu). Dugme "Rezerviši" na bilo kojem kanalu može voditi na `book/{slug}?l=<kratki kod>` i izvor
  se bilježi bez ikakvog vanjskog API-ja. **Ovo je jedini dio koji radi bez trećih strana** i dovoljan je za
  Instagram bio link / Google Business Profile "Zakaži" URL (linkovi koje biznis sam unese u svom profilu).
- `SlotFinder`/javni `slots` endpoint daje slobodne slotove (osnov za eventualni feed dostupnosti).
- `ProviderIcsBuilder` i Google Calendar OAuth (`CalendarGoogleOAuthController`, `GoogleOAuth`) su zasebna stvar
  (sinhronizacija kalendara pružaoca), ne rezervacije sa Googlea.

## Šta bi adapter trebao raditi (kad se dobije odobrenje)

1. Interfejs `ExternalBookingChannel` (`identifier()`, `availabilityFeed(Location): iterable`, `handleBooking(payload)`).
2. Feed dostupnosti i prijem rezervacije moraju proći isti `PublicBookingService::book` (limiti, licenca, depozit,
   RLS) kao web; nikad direktan upis termina.
3. Idempotentnost po vanjskom ID-ju rezervacije, potpis/autentikacija po zahtjevu provajdera, tenant kontekst
   iz mape lokacija ↔ ID kod provajdera (nova tenant tabela sa RLS-om i fixture-om).
4. Isključeno po defaultu (feature flag + kredencijali), kao ostale integracije.

## Šta mora potvrditi čovjek / treća strana prije koda

- Da li je region/vertikala podržana za Reserve with Google i pod kojim uslovima (partnerski program, ugovor).
- Meta: dostupnost "Book" dugmeta i način integracije za naš region; moguće da je dozvoljen samo link na booking URL.
- Pravni/uslovni tekstovi i obrada podataka klijenata kod trećih strana (nepotvrđeno; ne pretpostavljati).
