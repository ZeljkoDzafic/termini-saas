# Otvorene odluke

Status: 2026-12-10. Ovo je pregled za ljudsku odluku, ne preporuka koja se primjenjuje sama.

## OD-01 Cijene pretplate (RIJEŠENO 2026-12-10: 25 / 49 / 89 KM, dodatna lokacija 25 KM)

Odluka vlasnika: uzima se niža od dvije ponuđene opcije. `config/pricing.php`, javna stranica i testovi su usklađeni; limiti planova (`doctors`) nisu mijenjani. Tekst ispod je istorijski kontekst odluke.

Dva izvora u repou se razilaze:

| Izvor | Start | Srednji | Najviši | Dodatna lokacija |
| --- | --- | --- | --- | --- |
| `platform/config/pricing.php` (odluka 2026-12-05, javna stranica `/za-biznise`, testovi) | 30 KM (do 2 osobe) | 60 KM (do 6) | 90 KM (neograničeno) | 30 KM |
| `docs/product/PLAN-DO-PRODUKCIJE.md` P2-03 (radni prijedlog) | Solo 25 KM | Tim 49 KM (do 5 osoba) | Pro 89 KM (neograničeno, više lokacija) | nije navedeno |

Sidra konkurencije (`PLAN-KONKURENCIJA-2026-12.md`, nepotvrđeno nezavisno): TerminPlus 20 KM, Buky 49-159 KM.
Viber Business minimum (oko 115 EUR mjesečno) treba ugraditi u cijenu ako se nudi kao uključen kanal.

Stanje (ažurirano 2026-12-10): kod i testovi koriste 25/49/89 KM. Za buduću promjenu cijena mijenjaju se: `config/pricing.php` (iznosi, `doctors`), `config/plans.php` (ključevi `pricing_key` ostaju),
lang ključevi `b2b_plan_*` u 7 jezika, `tests/Feature/Public/ForPracticesPageTest.php`,
`tests/Feature/Billing/PlanEntitlementTest.php`, `PLAN-DO-PRODUKCIJE.md`.

Napomena uz kod (ispravljeno 2026-12-10, istorijski tekst): `SystemStatus::growth()` računao MRR iz `config('pricing.currencies.BAM')` po
`plan_code` (`start/pro/business`), a ključevi cijena su `start/practice/clinic`; za `pro` i `business` MRR se
trenutno računa kao 0. Treba ispraviti kroz `PlanCatalog::monthlyPrice()`.

## OD-02 Fiskalizacija: fail-closed ili "račun na uređaju"

Danas fail-closed. Regulatorna odluka za poreskog savjetnika; vezana za izbor prve jurisdikcije.

## OD-03 Prva fiskalna jurisdikcija i pilot gradovi

Vlasnik bira (FBiH, RS, HR, Srbija; vidi Z5 u planu konkurencije).

## OD-04 Konačno ime i domen

RIJEŠENO 2026-12-10 (ime): proizvod se u aplikaciji zove **NađiTermin**, domen **nadjitermin.com** (ASCII oblik `nadjitermin` u domenima, ID-jevima i ICS UID-u). Repo, namespace, config ključevi, baza i GUC `termini.*` ostaju. Mobilna aplikacija: "NađiTermin Biznis". Još otvoreno: registracija domena i zaštita imena, Play/App Store imena, e-mail adrese (`noreply@`, `platform@nadjitermin.com`) i SMS sender ID (do 11 znakova; "NadjiTermin" ima 11).
