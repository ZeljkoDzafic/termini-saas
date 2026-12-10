# Codex pregled PR #1-#4 (2026-12)

Ovo je zapis za ljudski pregled, ne definitivan zaključak. Izvor: GitHub API
(`issues/<n>/comments`, `pulls/<n>/comments`, `pulls/<n>/reviews`) za `ZeljkoDzafic/termini-saas`, pročitano 2026-12-10.

## Rezultat

Nijedan od četiri PR-a nema inline komentar ni formalni review (`pulls/<n>/comments` i `pulls/<n>/reviews` su prazni za sva
četiri). Postoje samo summary komentari bota `chatgpt-codex-connector[bot]`, pa nema konkretnih P1/P2 nalaza koje bi
trebalo ispraviti.

| PR | Grana | Codex stanje | Nalaz | Fajl | Severity | Status |
| --- | --- | --- | --- | --- | --- | --- |
| #1 | `chore/termini-p0-cleanup` | summary "Failed" (commit `7bdf173`), drugi komentar: "You have reached your Codex usage limits for code reviews" | nema (pregled nije izvršen; summary state ima `has_any_findings: true`, ali nijedan nalaz nije objavljen) | n/a | nepoznato | nepregledano; ponoviti kad se limit podigne |
| #2 | `feature/termini-billing-plans-deposits` | summary "Failed" (commit `09b9199`), isti "usage limits" komentar | nema (pregled nije izvršen; `has_any_findings: true` bez objavljenog nalaza) | n/a | nepoznato | nepregledano; ponoviti |
| #3 | `feature/termini-booking-crm-calendar` | "Completed" (commit `1808b7f`), `has_any_findings: false` | nema | n/a | n/a | zatvoreno |
| #4 | `feature/termini-design-locale` | "Completed" (commit `974403f`), `has_any_findings: false` | nema | n/a | n/a | zatvoreno |

Zaključak: PR #3 i #4 su pregledani bez nalaza; PR #1 i #2 Codex nije pregledao zbog dostignutog limita, pa "nema nalaza"
za njih NIJE potvrda ispravnosti. Preporuka je ponovni pokretanje Codex pregleda za #1 i #2 (ili ručni pregled) kad se
limit podigne; pregled sam radi nad već merge-ovanim kodom.

## Vlastiti nalazi (iz analize, ispravljeno na grani `chore/spec-and-codex`)

| Nalaz | Fajl | Severity (procjena) | Status |
| --- | --- | --- | --- |
| `waitlist_entries` i `reviews` bez RLS politike (izolaciju drži samo Eloquent scope) | `platform/database/migrations/0001_01_01_000053_enable_rls_waitlist_entries_and_reviews.php`, `platform/db/schema.sql` | P1 | ispravljeno; test `tests/Feature/Authorization/WaitlistReviewsRlsTest.php` (pada bez migracije, prolazi s njom) |
| PHPStan: prijavljeno 8 grešaka u `database/seeders/DemoSeeder.php` | `platform/database/seeders/DemoSeeder.php` | P2 | nije reprodukovano na `origin/main` (`1f074ce`): PHPStan level max prolazi bez grešaka (migrirana baza i bez baze). Vjerovatno stariji lokalni checkout prije commita `99004c0`; nije mijenjano |
| PHPStan: neupareni `@phpstan-ignore method.notFound` | `platform/tests/Feature/Filament/PracticePatientOverviewTest.php:91` | P3 | ispravljeno (ignore uklonjen); level max zelen |
| `SystemStatus::growth()` MRR za planove `pro` i `business` je 0 (plan kod `pro` naspram ključ cijene `practice`) | `platform/app/Domain/Platform/SystemStatus.php` | P2 | ispravljeno kroz `PlanCatalog::monthlyPrice()`; test `tests/Feature/Platform/SystemStatusMrrTest.php` |

## Napomene i ograničenja

- RLS za `reviews` ima dodatnu SELECT politiku za objavljene recenzije (javni prosjek ocjena u imeniku radi bez
  tenant konteksta). Putevi koji čitaju neobjavljene recenzije ili liste čekanja bez tenant konteksta
  (`Filament/Platform/Resources/Reviews/ReviewResource`, `Livewire/Patient/PatientPortal`) trebaju provjeru na stagingu pod
  ne-privilegovanom DB ulogom: lokalni testovi rade kao superuser koji zaobilazi RLS, pa to nije potvrđeno.
- Drift `db/schema.sql` naspram migracija (CI job `database`) nije pokrenut lokalno; DDL je ručno održan u skladu s ranijim blokovima.

## Dopuna (grana competitive-parity-code)

- Cross-tenant putevi za recenzije i liste čekanja pod ne-privilegovanom ulogom riješeni kroz migraciju 000070 (`CrossTenantAccess`, `PlatformAdminRlsContext`), test pod `SET ROLE`; vidi `docs/product/RLS-COVERAGE.md`. Stvarni staging još nije provjeren.
