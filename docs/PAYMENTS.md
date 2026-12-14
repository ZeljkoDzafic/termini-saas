# Plaćanja: pretplata platforme i zamjenjivi payment gateway (NađiTermin)

Status: radna dokumentacija (2026-12-14). Sve ovdje je preporuka za ljudski pregled, ne pravno ni računovodstveno rješenje.
Oznaka **[PROVJERA]** = nije potvrđeno naspram dokumentacije/sandboxa provajdera. Isti obrazac kao u `servisnaknjiga` i `autoskola-saas`
(`feat/payment-gateways`), prilagođen postojećem sloju NađiTermina.

## 1. Mapa postojećeg sloja (stanje prije ove grane)

| Sloj | Ko plaća kome | Gdje je u kodu | Stanje |
|---|---|---|---|
| **A. Pretplata platforme** | biznis → platforma | `Subscription` (`subscriptions`), `App\Domain\Billing\Subscriptions\*` (`SubscriptionGateway`, `SubscriptionGatewaySelector`, `SubscriptionBillingService`, `StripeSubscriptionGateway`, `MonriSubscriptionGateway` skeleton, `FakeSubscriptionGateway`), `POST /webhooks/subscriptions/{provider}`, tabela `subscription_events` (idempotencija), stranica "Plan i potrošnja" | Iza `SUBSCRIPTION_BILLING_DRIVER` (prazno = isključeno, plan mijenja platform admin). Plan se mijenja samo iz potpisanog webhooka. Nije bilo ručnog toka ni internog modela uplate. |
| **B. Plaćanje depozita/računa klijenta** | klijent → biznis (merchant nalog BIZNISA) | `App\Domain\Billing\Gateway\*` (`GatewaySelector`, `NullPaymentGateway`, Monri, Skrill), `OnlinePaymentService`, `DepositService`, `RefundGatewaySelector`, `config/payments.php` | Iza flagova, fail-closed. **Nije dirano** (drugi merchant, drugi tok). |

## 2. Šta je dodano (sloj A)

```
PAYMENTS_DRIVER=manual|monri|stripe   (zadano: manual; SUBSCRIPTION_BILLING_DRIVER ostaje kao rezerva)
```

**Kompatibilnost:** postojeće instalacije koje već imaju postavljen `SUBSCRIPTION_BILLING_DRIVER` (i ne postavljaju `PAYMENTS_DRIVER`) zadržavaju isto ponašanje: vrijednost se čita kao rezerva, uključujući prazan string (= isključeno). Zadano `manual` vrijedi samo kad nijedna od dvije varijable nije postavljena; eksplicitni `PAYMENTS_DRIVER` uvijek ima prednost.

- **`manual` driver** (`ManualSubscriptionGateway`): nalog za uplatu (primalac iz `config/legal.php` `company`, račun banke iz `PAYMENTS_MANUAL_*`, poziv na broj = 10-cifrena
  referenca, rok `PAYMENTS_MANUAL_DUE_DAYS`). **Fail-closed:** aktivan tek kad su račun banke, naziv i adresa primaoca upisani (placeholder `[...]` se ne računa); inače
  `SubscriptionGatewaySelector::enabled()` vraća `null` i nalog se ne izdaje. Nepoznat driver ne aktivira ništa. Ruta webhooka za `manual` je 404.
- **Zajednički interni model** `subscription_payments` (migracija `000309`, FORCE RLS: `tenant_isolation` + `platform_admin_access`): status `pending|paid|failed|cancelled|refunded`,
  `driver`, `amount_minor` (NULL kad provajder iznos ne javlja), `currency`, `reference_number` (jedinstven), `provider_reference`, `due_on`, `paid_at`, `confirmed_by_user_id`,
  `confirmation_note`, `last_reminded_at`, `refunded_amount_minor`; najviše jedan otvoren `manual` nalog po biznisu. Uplate koje potvrdi provajder (Stripe/fake webhook)
  upisuju se u istu tabelu (bez izmišljenog iznosa). Idempotencija webhooka ostaje u postojećoj `subscription_events` (nije dodana druga tabela `payment_webhook_events`, to je odstupanje od servisne/autoškole).
- **`SubscriptionPaymentService`** je jedino mjesto koje mijenja status uplate: `openManualOrder` (jedan otvoren nalog; drugi plan otkazuje stari), `confirmManually`
  (samo platform admin, obavezna napomena, audit `subscription_payment.confirm_manual`, aktivacija kroz isti `SubscriptionBillingService::handle` kao webhook), `recordProviderPayment`.
- **Događaj `App\Domain\Billing\Event\PaymentConfirmed`** (`payment.confirmed`): objavljuje se nakon potvrde (ručne ili webhookom), izvan transakcije; nosi samo identifikatore,
  iznos (može biti `null`) i valutu. **Hook za fiskalni sloj**: da li pretplata biznisa traži fiskalni račun je otvoreno pitanje (vidi §4), pa slušalac NIJE povezan.
- **Cijena nije izmišljena:** `PAYMENTS_SUBSCRIPTION_AMOUNT_<START|PRO|BUSINESS>_MINOR` ima prednost, inače mjesečna cijena iz `config/pricing.php` u valuti
  `PAYMENTS_SUBSCRIPTION_CURRENCY` (zadano BAM); bez izvora nalog se ne izdaje (`price_not_configured`).
- **UI:** biznis na "Plan i potrošnja" > "Nadogradi plan" dobija nalog za uplatu (obavijest sa podacima); platform admin u resursu "Uplate pretplate" klikne **Označi plaćeno**.
  Komanda `subscription-payments:remind` (dnevno 09:00) šalje podsjetnik vlasnicima (uloga `owner_admin`) za naloge kojima rok ističe u ≤ `PAYMENTS_MANUAL_REMINDER_DAYS_BEFORE` dana ili je istekao.
- Format poziva na broj prema modelu banke nije propisan (koristi se naša referenca) **[PROVJERA]** sa bankom/računovodstvom.

### Drajveri

| Driver | Aktivan kad | Kartica | Webhook | Napomena |
|---|---|---|---|---|
| `manual` (zadano) | `PAYMENTS_MANUAL_BANK_ACCOUNT` + `LEGAL_COMPANY_LEGAL_NAME` + `LEGAL_COMPANY_ADDRESS` | ne | ne | ručna potvrda |
| `stripe` | `STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` (+ `STRIPE_PRICE_*`) | da (Checkout, mode=subscription) | `POST /webhooks/subscriptions/stripe` | postojeće, nepromijenjeno; **[PROVJERA]** u Stripe sandboxu |
| `monri` | skeleton | ne | ne | `MonriSubscriptionGateway` i dalje baca "not configured" (nepromijenjeno); Monri za depozite je sloj B |
| `fake` | samo van produkcije | | | testovi |

## 3. Sigurnost

- Tajne samo iz env-a; u log idu samo driver, id uplate i ishod. Korisnik nikad ne vidi sirovu grešku provajdera.
- Plan se mijenja samo nakon (a) ručne potvrde platform admina ili (b) potpisanog webhooka; povratak sa stranice procesora nije dokaz uplate.
- `confirmManually` odbija korisnika bez `is_platform_admin`, praznu napomenu i nalog koji nije `pending`/`manual` (nema dvostruke aktivacije).

## 4. Otvorena pitanja

- Fiskalni račun/račun za B2B pretplatu (slušati `payment.confirmed`): pravni/računovodstveni pregled.
- Ugovor i sandbox sa Stripe/Monri prije uključivanja; implementacija Monri forme za pretplatu nije urađena (nepotvrđena dokumentacija).
- Povrat pretplate kroz provajdera nije implementiran (`refunded_amount_minor` je rezervisan).
- Cijene i paketi: vlasnik proizvoda (`config/pricing.php`, `config/plans.php`).
