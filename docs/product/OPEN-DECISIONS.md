# Otvorene odluke

Status: 2026-12-10. Ovo je pregled za ljudsku odluku, ne preporuka koja se primjenjuje sama.

## OD-01 Cijene pretplate (RIJEŠENO 2026-12-10: 25 / 49 / 89 KM, dodatna lokacija 25 KM)

Odluka vlasnika: uzima se niža od dvije ponuđene opcije. `config/pricing.php`, javna stranica i testovi su usklađeni; limiti planova (`doctors`) nisu mijenjani. Tekst ispod je istorijski kontekst odluke.

Istorijski kontekst (NE važi): do 2026-12-10 su se razilazili `config/pricing.php` (30 / 60 / 90 KM) i radni prijedlog iz `docs/product/PLAN-DO-PRODUKCIJE.md` P2-03 (Solo 25 / Tim 49 / Pro 89 KM). Odluka vlasnika je 25 / 49 / 89 KM, pa se stari iznosi 30 / 60 / 90 KM (nasljeđe iz dental-saas) ne koriste.

Sidra konkurencije (`PLAN-KONKURENCIJA-2026-12.md`, nepotvrđeno nezavisno): TerminPlus 20 KM, Buky 49-159 KM.
Viber Business minimum (oko 115 EUR mjesečno) treba ugraditi u cijenu ako se nudi kao uključen kanal.

Stanje (ažurirano 2026-12-14): kod i testovi koriste 25/49/89 KM. Jedini izvor cijena je `config/pricing.php` (šema `plans.<plan>.price.<VALUTA>`); vidi `docs/PRICING.md`. Za buduću promjenu cijena mijenjaju se: `config/pricing.php` (iznosi, `limits.staff`), `config/plans.php` (ključevi `pricing_key` ostaju),
lang ključevi `b2b_plan_*` u 7 jezika, `tests/Feature/Public/ForPracticesPageTest.php`,
`tests/Feature/Billing/PlanEntitlementTest.php`, `PLAN-DO-PRODUKCIJE.md`.

Napomena uz kod (ispravljeno, istorijski tekst): `SystemStatus::growth()` je ranije računao MRR iz `config('pricing.currencies.BAM')` sa ključevima
`start/practice/clinic`, pa je MRR za `pro` i `business` bio 0. Ispravljeno kroz `PlanCatalog::monthlyPrice()`, koji sada čita `pricing.plans.<plan>.price.<VALUTA>`.

## OD-02 Fiskalizacija: fail-closed ili "račun na uređaju"

Danas fail-closed. Regulatorna odluka za poreskog savjetnika; vezana za izbor prve jurisdikcije.

## OD-03 Prva fiskalna jurisdikcija i pilot gradovi

Vlasnik bira (FBiH, RS, HR, Srbija; vidi Z5 u planu konkurencije).

## OD-04 Konačno ime i domen

RIJEŠENO 2026-12-10 (ime): proizvod se u aplikaciji zove **NađiTermin**, domen **nadjitermin.com** (ASCII oblik `nadjitermin` u domenima, ID-jevima i ICS UID-u). Repo, namespace, config ključevi, baza i GUC `termini.*` ostaju. Mobilna aplikacija: "NađiTermin Biznis". Još otvoreno: registracija domena i zaštita imena, Play/App Store imena, e-mail adrese (`noreply@`, `platform@nadjitermin.com`) i SMS sender ID (do 11 znakova; "NadjiTermin" ima 11).
