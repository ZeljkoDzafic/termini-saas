# Quickstart — Termini SaaS

## Stanje repoa

Ovaj repo je trenutno **spec-kit + infra skeleton**. Laravel aplikacija (`platform/`) i Flutter app (`mobile/`) se bootstrapaju kroz faze iz `tasks.md`.

Kopirani su i prilagođeni obrasci iz `dental-saas`: CI/CD, Docker compose, AGENTS pravila, spec struktura i messaging adapteri (Telegram/Viber/WhatsApp/SMS).

## 1. Preduvjeti

- Docker + Docker Compose
- PHP/Composer lokalno opcionalno (može sve kroz container)
- Node 22+ za frontend build

## 2. Bootstrap platforme (Faza 0 / T001-T002)

```bash
# iz root-a repoa
cd /Users/zeljkodzafic/Documents/projekti/termini-saas

# kreirati Laravel app u platform/ (jednokratno)
# preporuka: laravel new platform --php=8.4
# zatim dodati Filament 4

cp .env.example .env
cp platform/.env.example platform/.env

docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
```

> Napomena: `docker-compose.yml` očekuje `platform/Dockerfile` i `platform/` kod. Prije T001/T002 kontejneri neće startati.

## 3. CI lokalno (kada platform postoji)

```bash
docker compose exec app vendor/bin/pint --test
docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec app php artisan test
```

## 4. Messaging adapteri

Kopirani kod: `platform/app/Domain/Notifications/*` i webhook kontroleri.

Potrebno prije korištenja:
- povezati sa stvarnim modelima (`Booking/Client` ili ekvivalent);
- dodati config/env ključeve iz `platform/config/notifications.php`;
- registrovati rute za webhooks (Telegram/Viber/Infobip);
- potvrditi DPA/opt-in pravila prije produkcije.

## 5. Redoslijed rada

1. Pročitati `constitution.md` i `spec.md`.
2. Uzeti prvi `[ ]` task iz `tasks.md`.
3. Implementirati uz testove i tenant isolation.
4. Oznaciti task `[x]` tek nakon prolaska provjera.
