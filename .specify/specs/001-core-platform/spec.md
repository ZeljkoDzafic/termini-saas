# Specifikacija: Termini SaaS Core Platform

## Cilj

Omogućiti uslužnim djelatnostima (frizeri, barberi, saloni ljepote, noktari, kozmetičari, masažeri, fitnes/trening studiji i sl.) da upravljaju terminima, klijentima, osobljem i uslugama kroz jedan multi-tenant sistem, a klijentima da lako pronađu biznis i rezervišu termin online.

## Akteri

- **Klijent (korisnik usluge):** pretražuje biznise/usluge, rezerviše/otkazuje termin, prima podsjetnike, vidi historiju.
- **Vlasnik/menadžer biznisa (tenant owner):** podešava organizaciju, lokacije, usluge, osoblje, radno vrijeme, pravila rezervacije, potvrđuje termine, vodi klijente.
- **Osoblje (izvršilac usluge):** vidi svoj raspored, upravlja svojim terminima/statusima, unosi napomene o izvedenom terminu.
- **Platform admin:** upravlja tenantima, planovima, limitima, feature flagovima, podrškom i sistemskim auditom.

## Prioritetne user stories

### US-01 — Registracija biznisa i onboarding (P0)

Kao vlasnik kreiram biznis nalog, osnovne podatke, prvu lokaciju i radno vrijeme.

**Acceptance**
- kreira se `organization` + owner membership;
- može postojati više lokacija;
- lokacija ima timezone, adresu, kontakt, radno vrijeme po danu;
- bez kompletiranog onboarding-a biznis nije javno listan.

### US-02 — Usluge i trajanje (P0)

Kao vlasnik definišem usluge koje klijenti mogu rezervisati.

**Acceptance**
- usluga ima naziv, opis, kategoriju, trajanje, buffer prije/poslije, cijenu ili "od" cijenu, aktivnost;
- usluga može biti javna ili interna;
- usluga može zahtijevati određenog člana osoblja ili bilo koga sa kompetencijom;
- deaktivirana usluga ne prima nove rezervacije.

### US-03 — Osoblje i raspored (P0)

Kao vlasnik dodajem osoblje i definišem kada su dostupni.

**Acceptance**
- osoblje pripada organizaciji (i opcionalno jednoj/više lokacija);
- osoblje ima radni raspored, pauze, odsustva/time-off;
- osoblje ima listu usluga koje može obavljati;
- odsustvo blokira nove slotove.

### US-04 — Online booking bez duplog termina (P0)

Kao klijent biram uslugu, osoblje (ili "prvi slobodan"), termin i potvrđujem rezervaciju.

**Acceptance**
- prikazuju se samo realno slobodni slotovi;
- slot se računa iz radnog vremena, trajanja usluge, buffera, postojećih termina i odsustava;
- potvrda termina prolazi transakcijski; dvostruki booking istog resursa je odbijen;
- klijent dobija potvrdu (email/SMS/push po konfiguraciji).

### US-05 — Upravljanje terminima (P0)

Kao vlasnik/osoblje mogu potvrditi, pomjeriti, otkazati ili označiti termin kao završen/no-show.

**Acceptance**
- statusi: `requested`, `confirmed`, `completed`, `cancelled`, `no_show`;
- otkazivanje bilježi razlog i ko je otkazao;
- pomjeranje provjerava dostupnost novog slota;
- historija promjena je auditovana.

### US-06 — Klijentski profil (P0)

Kao vlasnik vidim klijenta, kontakt podatke i historiju termina.

**Acceptance**
- klijent postoji u kontekstu organizacije (tenant-owned);
- bilješke osoblja su vidljive samo autorizovanim korisnicima tenant-a;
- klijent može vidjeti vlastitu historiju i predstojeće termine.

### US-07 — Podsjetnici i obavijesti (P1)

Kao klijent dobijam podsjetnik prije termina.

**Acceptance**
- podsjetnik se šalje po konfigurisanom vremenu (npr. 24h/2h);
- kanal može biti email/SMS/push;
- neuspjela isporuka se loguje i može retry-ovati;
- opt-out/preference se poštuju.

### US-08 — Javni profil i direktorijum (P1)

Kao klijent mogu pronaći biznis po gradu/kategoriji/usluzi i vidjeti javni profil.

**Acceptance**
- javni profil prikazuje naziv, opis, lokaciju, usluge, cijene "od", radno vrijeme, kontakte;
- samo aktivni i kompletirani biznisi su javno vidljivi;
- javni endpointi ne izlažu privatne napomene ni interne podatke.

### US-09 — Naplata i evidencija (P1)

Kao vlasnik evidentiram cijenu termina i status naplate.

**Acceptance**
- termin može imati povezanu naplatu/stavke;
- statusi naplate: `unpaid`, `partially_paid`, `paid`, `refunded`, `void`;
- izvještaj pokazuje termine i prihod po periodu/lokaciji/osoblju.

### US-10 — Platform admin (P1)

Kao platform admin upravljam tenantima i zdravljem sistema.

**Acceptance**
- admin vidi listu organizacija, status, plan, osnovne metrike;
- može deaktivirati/problematični tenant;
- pristup je strogo ograničen na platform admin rolu;
- akcije se auditiraju.

## Funkcionalni zahtjevi

- FR-001: Tenant kontekst (`organization_id`) na svakom tenant-owned zahtjevu.
- FR-002: Role/permission provjera na backendu (policy/gate).
- FR-003: Booking engine računa slotove deterministički.
- FR-004: DB + transakcijska zaštita od duplog bookinga.
- FR-005: Audit log za kritične radnje.
- FR-006: Public API za direktorijum i booking (bez privatnih podataka).
- FR-007: Notifikacioni adapteri (email obavezan, SMS/push pluggable).
- FR-008: Lokalizacija UI/poruka (bs/hr/sr/en početno).
- FR-009: Izvoz klijentskih/terminskih podataka za vlasnika (CSV).
- FR-010: Soft-delete/deaktivacija gdje je potrebno, bez gubitka audit traga.

## Nefunkcionalni zahtjevi

- P95 javni booking API < 400ms bez eksternih poziva.
- Dostupnost ciljno 99.5% za MVP.
- Svi tajni podaci kroz env/secrets manager.
- Backup baze dnevno, restore test prije produkcije.
- WCAG AA za ključne booking tokove.
- Mobile-first UI.

## Edge cases

- preklapanje termina pri istovremenom kliku dva klijenta;
- promjena radnog vremena dok postoje budući termini;
- osoblje radi na više lokacija;
- klijent bez emaila (samo telefon);
- no-show i kasni dolazak;
- vremenske zone i prelazak DST;
- otkazivanje od strane biznisa (obavijest klijentu).

## Van opsega MVP

- puni fiskalni računi po jurisdikcijama;
- marketplace plaćanja/escrow;
- AI dijagnoza/preporuke tretmana;
- klinički/medicinski moduli;
- kompleksni loyalty programi.
