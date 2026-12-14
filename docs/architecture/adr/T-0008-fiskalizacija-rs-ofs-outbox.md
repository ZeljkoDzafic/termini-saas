# T-0008: Fiskalizacija Republike Srpske preko OFS ESIR API-ja, kroz outbox

## Status

Predloženo (pilot; nije provjereno na stvarnom uređaju ni sandboxu)

## Datum

2026-12-14

## Kontekst

Raniji fiskalni sloj (T1206) pretpostavljao je da je fiskalizacija u BiH "uređaj-orijentisana" i imao je po jedan HTTP skelet za FBiH, RS, Srbiju i MK
sa izmišljenim putanjama i poljima (npr. `/fiskalni-racun`, `/fiscal/receipts`, `tax_label` iz env-a). Za Republiku Srpsku to je pogrešna premisa:
Zakon o fiskalizaciji (Sl. glasnik RS 15/22) uvodi centralni sistem Poreske uprave (SUF); račun izdaje ESIR sa PFR-om i bezbjednosnim elementom,
a ESIR ne smije mijenjati podatke iz PFR-a niti koristiti poreske stope koje PFR ne vrati. Vlasnik je odlučio da se RS fiskalizacija radi isključivo
preko OFS-a (Aero Centar Krila), čiji uređaj OFS P5 EFU ima javnu API dokumentaciju (https://api.ofs.ba). Za FBiH nema javne specifikacije.
Sinkroni poziv u transakciji sa zaključanim redom fakture priznaje rizik "fiskalizovano kod poreske, a nije evidentirano kod nas" i drži red
zaključanim za vrijeme HTTP poziva.

Ograničenja: Ustav §3 (RLS), §7 (nema kliničkih podataka u eksternim sistemima), fail-closed fiskalizacija, tajne ne idu u log.

## Odluka

1. Uvodi se jurisdikcija-neutralan interfejs `App\Support\Fiscal\FiscalAdapter` (issue, refund, copy, attention, reconcile) i zajednički paket
   `app/Support/Fiscal/` bez zavisnosti od domena aplikacije, da se prenos u ostale proizvode svede na kopiranje.
2. `OfsRsFiscalAdapter` (`ba-srp`) govori samo dokumentovane endpointe OFS API-ja; poreske oznake isključivo iz `/api/status`; PIN se ne unosi kroz naš UI;
   izgled računa je samo slika iz odgovora; `journal` se ne čuva. `FbihFiscalAdapter` (`ba-fbih`) je fail-closed skelet koji baca "not available".
3. Slanje ide kroz transakcioni outbox `fiscal_outbox` (ADR-0006 obrazac): HTTP nikad unutar DB transakcije; `RequestId` (32 hex) je ključ idempotentnosti;
   statusi `pending | sent | failed | needs_reconcile`; backoff; nepoznat ishod se razrješava provjerom po `RequestId` (komanda `fiscal:reconcile`),
   a ako je prozor provjere istekao ne šalje se ništa bez ljudske potvrde.
4. Mod po organizaciji (`off | optional | required`) u `fiscal_settings`; platformski prekidac `FISCALIZATION_BA_SRP_ENABLED` (zadano `false`) zaustavlja svako slanje.
   `required` je fail-closed: faktura ostaje `issued` ("čeka fiskalizaciju") dok ne postoji fiskalni račun. Postojeći `FiscalMode`/`FiscalNotice`/
   `external_device_fallback` ostaju; za RS obavijest nestaje tek kad je OFS stvarno aktivan.
5. Nove tabele (`fiscal_settings`, `fiscal_outbox`, `fiscal_receipts`, `fiscal_item_codes`, `invoice_lines`) su tenant-scoped sa FORCE RLS; API ključ uređaja
   je šifrovan na nivou aplikacije.
6. Stavke na računu: naziv usluge iz kataloga (nikad naziv stavke cjenovnika), stabilan numerički kod (GTIN) iz `fiscal_item_codes`.

## Posljedice

### Dobijamo

- Ispravan model RS fiskalizacije prema dokumentaciji proizvođača; poznat i izolovan skup pretpostavki.
- Nema HTTP poziva u transakciji; pad procesa poslije slanja ne dovodi do dvostruke fiskalizacije (provjera po `RequestId`).
- Isti paket se prenosi u ostale proizvode.

### Plaćamo

- Nova tabela stavki faktura (`invoice_lines`) i outbox sa operativnim nadzorom (zaglavljeni redovi, ljudska provjera nakon isteka prozora).
- Dodatna zavisnost od treće strane (OFS) i od njihove nedokumentovane šeme grešaka; implementacija je neprovjerena na uređaju.
- Lokalni uređaj u biznisu nije dostupan oblaku bez VPN-a/agenta; agent nije implementiran.
- Server zove URL koji unosi vlasnik (SSRF rizik, djelimično ublažen `FiscalUrl`).

## Razmatrane alternative

### Nastaviti sa sinkronim HTTP skeletima

Odbačeno: pogrešan model i izmišljena polja; red zaključan za vrijeme HTTP poziva; nema rekonsilijacije.

### Lokalni agent u biznisu kao zadani transport

Odloženo: tehnički najbolja opcija za uređaj u LAN-u, ali traži distribuciju i podršku; `local` i `cloud` transport dijele isti klijent pa agent ostaje mogući dodatak.

### Vlastito odobrenje ESIR-a kod Poreske uprave

Odbačeno za sada (odluka vlasnika: OFS). Interfejs `FiscalAdapter` to ne isključuje.

## Reference

- [`docs/FISCALIZATION-RS-OFS.md`](../../FISCALIZATION-RS-OFS.md), [`docs/FISCAL-PORT-GUIDE.md`](../../FISCAL-PORT-GUIDE.md)
- ADR-0006, ADR-0007, ADR-0013 su u `dental-saas` (nisu preneseni u ovaj repo); vidi AGENTS.md pravila 2 i 12.
- `FISKALIZACIJA-RS-2026-12.md` i `FISKALIZACIJA-FBIH-SRBIJA-2026-12.md` (istraživanje, radni direktorij vlasnika)
- https://api.ofs.ba, https://ofs.ba
