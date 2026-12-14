# Prenos fiskalnog sloja (OFS, RS) u ostale proizvode

Pilot je urađen u Moj Zubar (`dental-saas`, grana `feat/fiscal-ofs-rs`). Ovaj vodič je lista koraka i fajlova za prenos u `autoskola-saas`,
`termini-saas`, `veterinar-saas` i `mojpsihoterapeut`. **Nijedan od tih repoa nije dirnut u ovom radu, a ovaj vodič nije provjeren prenosom**:
stanje drugih repoa je preuzeto iz istraživanja (`FISKALIZACIJA-RS-2026-12.md` §6) i mora se provjeriti pri prenosu. Preduslovi iz
[FISCALIZATION-RS-OFS.md](FISCALIZATION-RS-OFS.md) §7-8 (odgovor PURS, ugovor sa OFS-om, test uređaj) važe za sve proizvode. Ne prenositi prije nego što
pilot prođe sandbox poreske uprave: pretpostavke iz §6 tog dokumenta mogu promijeniti kod.

## 1. Šta se kopira bez izmjena (zajednički paket)

Cijeli direktorij `platform/app/Support/Fiscal/` (nema zavisnosti od modela, tenancy-ja ni Filamenta; koristi samo `Http`, `Cache`, Carbon, `bcmath`):

```
FiscalAdapter.php  FiscalAdapters.php  FiscalKind.php  FiscalOperatingMode.php  FiscalOutcomeStatus.php
FiscalPaymentType.php  FiscalTransport.php  FiscalUrl.php
Dto/{DeviceStatus,FiscalItem,FiscalOutcome,FiscalPayment,FiscalProfile,FiscalReference,FiscalRequest}.php
Exceptions/{FiscalConfigurationException,FiscalException,FiscalNotAvailableException}.php
Fbih/FbihFiscalAdapter.php
Ofs/{OfsClient,OfsReply,OfsRsFiscalAdapter}.php
```

Test za paket: `tests/Unit/FiscalOfsAdapterTest.php` i `tests/Feature/Billing/Support/FakeOfsDevice.php` (lažni uređaj; kopirati zajedno).

## 2. Šta se kopira i prilagođava (lijepak, zavisi od domena)

| Fajl u Moj Zubar | Šta prilagoditi |
|---|---|
| `database/migrations/0001_01_01_000050_create_fiscal_tables.php` + dodatak u `db/schema.sql` (ako repo ima snapshot) | Redni broj migracije; naziv tabele faktura/cjenovnika/stavki (`invoices`, `price_items`); naziv RLS varijable (`dentalhub.organization_id`) i tenant kolone (`organization_id` može biti `tenant_id`/`school_id`...). `invoice_lines` samo ako proizvod nema stavke faktura. |
| `app/Models/{FiscalSetting,FiscalOutbox,FiscalReceipt,FiscalItemCode,InvoiceLine}.php` | Tenancy trait (`BelongsToTenant`), ime FK-a prema fakturi/kataloga. |
| `app/Domain/Billing/Fiscalization/Ofs/FiscalRouting.php` | Kako se određuje jurisdikcija organizacije (vidi §3 ispod, kritično za psihoterapeuta). |
| `.../Ofs/InvoiceFiscalRequestBuilder.php`, `FiscalItemCodes.php`, `FiscalPaymentMapper.php` | Mapiranje stavki (naziv usluge iz kataloga, nikad slobodan tekst), načina plaćanja (enum `PaymentMethod`), tekst generičke stavke. **Ne šaljite ime korisnika, polaznika, životinje, vlasnika ni opis zahvata.** |
| `.../Ofs/FiscalOutboxService.php`, `FiscalOutboxProcessor.php`, `FiscalProfileFactory.php`, `FiscalSettingsService.php`, `FiscalPlatformOverview.php` | Pomoćni servisi tenancy-ja (`RunsInOrganization`, `SetsPostgresTenantVariable`, `AuditLogger`/`AuditEvent`); ako ih repo nema, zamijeniti vlastitim ekvivalentima. `markInvoiceFiscalized` piše kolone fakture i statuse (`InvoiceStatus`). |
| `app/Jobs/ProcessFiscalOutbox.php`, `app/Console/Commands/{ProcessFiscalOutboxCommand,ReconcileFiscalOutboxCommand}.php`, dvije linije u `routes/console.php` | Queue/scheduler konfiguracija repoa. |
| `config/fiscalization.php` (ključ `ba-srp`), `.env*.example` | Uskladiti sa postojećim `config/fiscalization.php` ili `config/fiscal.php` (vidi §3). Platformski prekidac `FISCALIZATION_BA_SRP_ENABLED` mora ostati `false`. |
| `app/Providers/AppServiceProvider.php` (bind `InvoiceService`) | Mjesto gdje se `FiscalOutboxService` daje servisu koji prevodi fakturu u `paid`. |
| `InvoiceService::markPaid/issue` + `CollectPaymentService::finalize` | Poziv outbox toka umjesto sinkronog adaptera; `issue` mora upisati stavke (`invoice_lines`). Zadržati stari tok kad je mod `off`. |
| `app/Domain/Billing/Fiscalization/FiscalMode.php` (RS grana) | Samo ako repo ima `FiscalMode`/`FiscalNotice`. |
| `app/Filament/Practice/Pages/FiscalSettings.php`, `app/Filament/Practice/Support/FiscalInvoiceState.php`, `resources/views/filament/practice/{pages/fiscal-settings,invoices/fiscal-receipt}.blade.php`, akcije u `InvoiceActions.php`, sekcija u `InvoiceInfolist.php`, `ViewInvoice.php` | Naziv panela/resursa; ako repo nema Filament (Laravel + Blade), napisati ekvivalentnu stranicu nad `FiscalSettingsService`. |
| `app/Filament/Platform/Pages/FiscalOverview.php` + blade | Samo ako proizvod ima platform panel. |
| `lang/*/practice.php` (grupa `fiscal`) i `lang/*/platform.php` (ključevi `fiscal_*`) | Tekstovi su u 7 jezika; ostali repoi mogu imati drugi skup jezika i drugu strukturu prevoda. |
| `app/Console/Commands/DeployCheck.php` (`RLS_TABLES`) | Samo ako repo ima takav gate. |
| Testovi: `tests/Feature/Billing/{OfsFiscalizationTest,FiscalRlsTest}.php`, `tests/Feature/Filament/PracticeFiscalSettingsTest.php`, izmjene `FiscalizationTest`/`PracticeFiscalNoticeTest` | Fixture-i (`BookingFixtures`, `PracticeSchedulingFixtures`) su iz Moj Zubar; zamijeniti kreiranjem organizacije/fakture u tom repou. |

## 3. Opšti koraci po repou

1. Grana iz najnovijeg `main`; **prvo pročitati** šta repo već ima (`config/fiscalization.php`, `Fiscalization*`, jobovi, migracije fiskalnog traga na fakturi).
2. Kopirati `app/Support/Fiscal/` i test paketa; pokrenuti `tests/Unit/FiscalOfsAdapterTest.php` (mora proći bez baze).
3. Dodati migraciju, modele, lijepak i prilagoditi tenancy (RLS politika, trait).
4. Ukloniti ili neutralisati stari RS adapter sa izmišljenim putanjama; FBiH adapter pretvoriti u fail-closed (`FbihFiscalAdapter`). Provjeriti komentare koji tvrde da je RS "uređaj-orijentisan".
5. Povezati `markPaid` na outbox (mod `off` = stari tok), dodati komande u scheduler.
6. Panel: stranica za postavke i stanje na fakturi (ili ekvivalent).
7. Testovi: svi scenariji iz `OfsFiscalizationTest` koji se odnose na proizvod; RLS test za nove tabele; test da u zahtjevu nema podataka specifičnih za proizvod (pacijent, polaznik, životinja...).
8. Dokumentacija: ADR u repou, stavke u release checklist-i, napomena u DPIA/pravnim dokumentima (OFS kao primalac/obrađivač).
9. Pint + PHPStan bez povećanja baseline-a; cijeli suite.

## 4. Specifičnosti po proizvodu

Ovo je iz istraživanja, ne iz čitanja koda u ovom radu; provjeriti.

- **autoskola-saas (Vozačka)**: već ima fiskalni trag na fakturi (`fiscal_receipt_number`, `fiscal_jurisdiction`, `fiscalized_at`, `fiscal_payload`) i `FiscalPayload` allowlist; `fiscal_receipts` dopunjuje, ne zamjenjuje ih (isti obrazac kao ovdje). Postojeće pravilo "ne šalje se naziv stavke ni ime polaznika" je strože od OFS zahtjeva (OFS traži `name` i `gtin`): koristiti neutralan naziv ("Obuka") i kod iz kataloga. **Rate**: svaka rata je plaćanje (promet ili avans); ovaj paket **ne pokriva avans**, pa rate ne uključivati dok se ne riješe sa PURS. Refundacija ide kroz `RefundService`: pozvati `enqueueRefund` (poziv na broj fiskalnog računa). Najmanje test pokrivenosti u postojećem sloju.
- **termini-saas (NađiTermin)**: isti sloj kao Moj Zubar, plus depoziti, vaučeri, paketi, provizije. To su **avansi** (`Advance`, `/api/invoices/final`) koje ovaj paket NE implementira; prije prenosa treba ih dodati (adapter + outbox vrste) i dobiti odgovor PURS o trenutku prometa. Do tada ne uključivati mod `required` za organizacije sa depozitima.
- **veterinar-saas (Moj Veterinar)**: stariji dizajn (`FiscalizationService`, job `FiscalizeInvoice` sa `tries=1`, `fiscalization_logs`, ključevi jurisdikcije `fbi/rs/serbia/mk`, default zadana jurisdikcija `fbi`). Zamijeniti ga ovim paketom: ukloniti nepostojeći `RsAdapter` i izmišljene default endpointe; jurisdikcija iz organizacije (ne globalno); provjeriti da `request_payload` i `getMessage()` u starom logu ne cure podatke o životinji/vlasniku; depoziti = avansi (isto kao termini).
- **mojpsihoterapeut**: `Services/Fiscal/FiscalService` + `config/fiscal.php`. **Ključ `RS` tamo znači Srbiju, ne Republiku Srpsku**: jurisdikcija se vezuje za državu terapeuta (`BA`, `HR`, `RS`). Pri prenosu: (a) jurisdikciju za BiH određivati po entitetu (`BA-SRP` => `ba-srp`, `BA-BIH` => `ba-fbih`), a `RS` ostaviti isključivo za Srbiju (i ne dirati dok se Srbija ne radi); (b) postojeći payload je sličan OFS-u ali sa greškama koje treba ispraviti prije prvog poziva: `referentDocumentNumber` se puni našim brojem fakture (u OFS-u je to broj fiskalnog računa), `paymentType` je zakucan na `Cash`, `labels` zadano `E` (oznake samo iz `/api/status`), `gtin` iz `sort_order` (nestabilno; koristiti `fiscal_item_codes`), `dateAndTimeOfIssue` se šalje bez dokaza da važi za `Normal`; (c) zadržati fail-closed (`FiscalizationDisabledException`, `deploy:check`) i neutralni naziv usluge, naročito jer su podaci zdravstveni i osjetljivi.
- **servisnaknjiga**: ne prenositi bez izričitog zahtjeva vlasnika (ADR-0004 "bez fiskalizacije u MVP-u").

## 5. Provjera prenosa

- `fiscal_*` tabele imaju `relforcerowsecurity = true` i politiku `tenant_isolation` (test sličan `FiscalRlsTest`).
- Platformski prekidac je `false`, a `php artisan fiscal:process` ispiše da je fiskalizacija isključena.
- Ključ uređaja se ne pojavljuje u `json_encode` modela, auditu, outbox-u ni izlazu komandi.
- U izlaznom zahtjevu nema podataka specifičnih za proizvod; `journal` se nigdje ne čuva ni ne prikazuje.
