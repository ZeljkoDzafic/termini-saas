# Javni cjenovnik (/za-biznise, /cijene)

Stanje: 2026-12-14. Ovaj dokument je preporuka za ljudski pregled, ne konačna odluka.

## Gdje se mijenjaju cijene

- **Cijene**: isključivo `platform/config/pricing.php` (`plans.<plan>.price` po valuti `BAM`/`EUR`/`RSD`/`MKD`). Čitaju ih: sekcija `#cijene` na `/za-biznise`, stranica `/cijene`, skrivena `/predstavljanje`, komponenta `<x-pricing.plans>`, `PlanCatalog::monthlyPrice()` (MRR, panel "Plan i potrošnja") i platform widget.
- **Šema** (ista u svim proizvodima): `currencies`, `default_currency` (po jeziku), `period`, `recommended`, `publish_proposed` (`PRICING_PUBLISH_PROPOSED`), `contact_email` (`SALES_CONTACT_EMAIL`), `cta_route`, `plans` (`plan_code`, `price`, `extra_location`, `limits`, `trial_days`, `proposed`).
- **Limiti**: `staff` i `locations` žive uz plan u `pricing.php`, a `config/plans.php` ih čita preko `pricing_key` (`PlanCatalog::resolveLimit`): jedan izvor, bez dupliranja. Ostali limiti, kanali i funkcije su u `config/plans.php` i stranica ih ne prikazuje.
- **Nazivi i opisi planova**: lang ključevi `ui.b2b_plan_<plan>` i `ui.b2b_plan_<plan>_for` (nisu mijenjani; nazivi su Start / Biznis / Mreža).
- **Šema je promijenjena** (cijene nisu): ranije `currencies.<VALUTA>.<plan>`, sada `plans.<plan>.price.<VALUTA>`. Čitaoci (`PlanCatalog::monthlyPrice`/`resolveLimit`, `for-practices`) su prebačeni i testovi ažurirani.
- **Platform admin**: widget "Cjenovnik (samo pregled)" na početnoj stranici panela `/platform` (plan, cijena iz configa, broj biznisa sa pretplatom na planu). Samo čitanje.

## Šta je odlučeno (vlasnik proizvoda, 2026-12-10; niža od dvije ponuđene opcije)

Start 25 KM (do 2 osobe, 30 dana besplatno za jednu osobu), srednji plan 49 KM (do 6 osoba), najviši 89 KM (neograničeno) + 25 KM po dodatnoj lokaciji; mjesečno. EUR 13/25/45 (+13), RSD 1500/2900/5300 (+1500), MKD 800/1550/2800 (+800) su okvirni preračuni (1 EUR = 1,95583 KM); stranica to i navodi. Ove cijene nisu mijenjane, samo je izmijenjena struktura configa i izdvojena komponenta. Raniji iznosi 30/60/90 KM (OD-01 u `docs/product/OPEN-DECISIONS.md`) su istorijski.

## Šta je otvoreno

- PDV/fiskalni tretman: stranice ispisuju samo neutralnu napomenu iz `lang/<locale>/pricing.php` (`tax_note`). [PROVJERA] tekst i tvrdnje prije objave.
- `SALES_CONTACT_EMAIL`: bez njega se dugme "Javite nam se" ne prikazuje.
- Tekst `ui.b2b_pricing_body` kaže "Svaki paket ima sve funkcije programa", a `config/plans.php` razlikuje kanale i funkcije po planu (npr. `deposits`, `vouchers`, `packages` samo od srednjeg plana). [PROVJERA] uskladiti tekst prije objave; ovdje nije mijenjan jer je dio odlučenog copyja.

## Ponašanje kad cijena nije postavljena

Ako je `price` `null` (ili je plan `proposed` a `PRICING_PUBLISH_PROPOSED=false`), kartica prikazuje "Cijena na upit" bez broja, dugme prijave se ne prikazuje (ostaje "Javite nam se" kad je postavljen `SALES_CONTACT_EMAIL`), a Schema.org `Offer` se ne emituje za taj plan.

## Jezici i navigacija

`sr` (zadano), `sr-Cyrl`, `bs`, `hr`, `sl`, `mk`, `en`. Link "Cijene" (zaglavlje, mobilni meni i podnožje) vodi na `/cijene`; sekcija `#cijene` na `/za-biznise` koristi istu komponentu. `/cijene` je samostalna stranica sa istom komponentom, vlastitim kanonskim URL-om, SEO meta podacima i stavkom u `/sitemap.xml`. Preklopnik valute (Alpine) postoji samo u ovom proizvodu i u dental-saas; ostali proizvodi prikazuju zadanu valutu i ostale iznose pored nje.
