# Termini SaaS

Regionalni, multi-tenant SaaS za uslužne djelatnosti koje rade na termine: frizeri, barberi, saloni ljepote, noktari, kozmetičari, masažeri, studioi i slični biznisi.

Projekat je **spec-kit baziran**: specifikacija je izvor istine prije implementacije. Polazna domen-specifikacija i dio operativnih obrazaca izvučeni su iz `dental-saas` projekta i prilagođeni domeni termina (bez kliničkog kartona, odontograma i zdravstvenih tokova).

## Šta proizvod radi

- **Business OS (Laravel + Filament):** lokacije, osoblje, usluge, trajanja, radno vrijeme, kalendar, klijenti, termini, podsjetnici, naplata/osnovni izvještaji.
- **Klijentski portal / web booking:** javni profil biznisa, izbor usluge i termina, potvrda/otkazivanje po pravilima, historija termina.
- **Mobilna aplikacija (Flutter):** pregled termina, brzo zakazivanje, podsjetnici, profil klijenta; isti javni API kao web.
- **Platform admin:** tenant onboarding, planovi, feature flagovi, audit i operativa.

## Ključna odluka

Termin je kapacitetski događaj: ne smije se potvrditi bez slobodnog osoblja i (po potrebi) resursa. Multi-tenant izolacija je obavezna (`organization_id` na svakom tenant zapisu).

## Tehnologije

- Laravel 12, PHP 8.4, Filament 4
- PostgreSQL 17 (+ `btree_gist` za zaštitu od preklapanja termina)
- Redis, Horizon, queue
- S3-kompatibilan storage (MinIO lokalno)
- Docker / FrankenPHP
- Flutter mobilna aplikacija + PWA
- GitHub Actions CI/CD (quality, assets, database/schema drift, secret scan, deploy webhook)

## Struktura

```text
termini-saas/
├── platform/                 # Laravel aplikacija (kreira se u prvoj implementacionoj fazi)
├── mobile/                   # Flutter aplikacija
├── docs/                     # product/architecture/operations/agents
├── .specify/
│   ├── memory/constitution.md
│   └── specs/001-core-platform/
│       ├── spec.md
│       ├── plan.md
│       ├── data-model.md
│       ├── tasks.md
│       └── quickstart.md
├── .github/workflows/        # CI + deploy
├── docker-compose.yml        # lokalni dev (očekuje ./platform)
└── docker-compose.prod.yml
```

## Spec-kit dokumenti

| Dokument | Svrha |
|---|---|
| [Constitution](.specify/memory/constitution.md) | Neprikosnovena pravila |
| [Spec](.specify/specs/001-core-platform/spec.md) | Zahtjevi, user stories, acceptance |
| [Plan](.specify/specs/001-core-platform/plan.md) | Arhitektura i faze |
| [Data model](.specify/specs/001-core-platform/data-model.md) | Entiteti i relacije |
| [Tasks](.specify/specs/001-core-platform/tasks.md) | Izvršivi backlog |
| [Quickstart](.specify/specs/001-core-platform/quickstart.md) | Lokalno podizanje |

## Izvučeno iz dental-saas (korisno)

- Monorepo disciplina (`platform/` + `mobile/` + root docs/spec).
- CI gate: Pint, PHPStan (Larastan), PHPUnit, Vite build, migracije + schema drift, gitleaks.
- Deploy obrazac: GitHub Actions workflow_run nakon uspješnog CI-ja, Coolify webhook.
- Docker obrazac: app/worker/scheduler/postgres/redis/minio/mailpit.
- AGENTS pravila: spec prije koda, tenant izolacija, audit, bez tajni u repou.
- API-first pristup: web i Flutter dijele isti javni ugovor.

## Šta je namjerno izbačeno

- Klinički karton, odontogram, dijagnoze, anamneza, nalazi, DICOM.
- Zdravstveni consent/grant tokovi specifični za ordinacije.
- Hitna medicinska trijaža.
- Regulatorni zdravstveni obrasci.

## MVP granica

MVP: tenant/onboarding, lokacija, usluge, osoblje, radno vrijeme, online booking sa anti-double-booking pravilom, klijentski profil, podsjetnici (email/SMS adapter), osnovna naplata evidencija i javni profil biznisa. Sve ostalo ide fazno kroz `tasks.md`.
