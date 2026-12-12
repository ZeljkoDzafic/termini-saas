# Odvojen build stage samo za Vite/Tailwind/Alpine pipeline (resources/{css,js}) — finalna
# FrankenPHP slika namjerno ne nosi Node.js, samo gotov public/build izlaz iz ovog stage-a.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json* ./
# `npm ci`, ne `npm install`: instalira TACNO ono sto pise u package-lock.json i pukne ako lock i
# package.json nisu usaglaseni. `npm install` bi u produkcijskom buildu smio tiho podici verziju
# (i lock fajl koji nastane u kontejneru se ionako baca), pa isti commit ne bi davao istu sliku.
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources/css resources/css
COPY resources/js resources/js
COPY resources/views resources/views
# panel-utilities.css skenira i Filament PHP klase (Tailwind klase u schema komponentama).
COPY app/Filament app/Filament
RUN npm run build

# Zajednicki PHP sloj: runtime slika I composer stage dijele ISTE ekstenzije.
#
# Ovo je namjerno, ne kozmetika. `composer install` provjerava platform zahtjeve prema PHP-u
# slike u kojoj se izvrsava, a filament/support trazi ext-intl i laravel/horizon ext-pcntl —
# nijedan nije u zvanicnoj `composer:latest` slici. Dok je vendor stage bio `FROM composer:latest`,
# produkcijski build NIJE PROLAZIO uopste ("requires ext-intl * -> it is missing from your
# system", composer exit 2), pa je Coolify deploy padao na prvom buildu. Ne "rjesavati" to sa
# `--ignore-platform-req`: to samo pomjera isti kvar sa builda na runtime, gdje se vidi kao
# 500 iz Filamenta umjesto kao jasna greska u build logu.
FROM dunglas/frankenphp:php8.4 AS base

# Bazni frankenphp image ne nosi pdo_pgsql, intl, zip ni pcntl. Bez njih aplikacija
# ne moze otvoriti konekciju na PostgreSQL, Filament pada na intl, a Horizon trazi pcntl.
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
        libicu-dev \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        unzip \
        git \
        # pgrep — healthcheck `scheduler` servisa u docker-compose.prod.yml (schedule:work nema
        # ni port ni status komandu, jedini signal da je ziv je sam proces).
        procps \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        intl \
        zip \
        bcmath \
        gd \
        pcntl \
        opcache \
    && rm -rf /var/lib/apt/lists/*

# Pinovana verzija, ne `composer:latest`: `latest` znaci da isti commit moze dati razlicit build
# sutra (nereproducibilno), a mutabilan tag tjera BuildKit na provjeru manifesta pri svakom
# buildu — sto na anonimnom Docker Hub nalogu zna vratiti "429 Too Many Requests" i oboriti deploy.
COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

# Zaseban stage za PHP zavisnosti — odvojen od koda da promjena app/** ne pokrene ponovni
# composer install (Docker layer cache po koraku). `--no-dev` (produkcija, DEPLOYMENT.md) —
# ovaj stage se NE koristi u lokalnom `docker compose up` (koji radi preko dev bind mounta i
# `docker compose exec app composer install` sa dev zavisnostima), samo za produkcijsku sliku.
FROM base AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist
COPY . .

# `.dockerignore` NAMJERNO iskljucuje sadrzaj storage/framework/* i storage/logs (runtime smece
# ne pripada build kontekstu), pa ti direktoriji ovdje ne postoje — a `composer dump-autoload`
# okida `artisan package:discover`, koji podize cijeli framework i puca sa
# "Please provide a valid cache path." Bez ovog mkdir-a build NE PROLAZI.
RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/app/private \
        storage/logs \
        bootstrap/cache

RUN composer dump-autoload --no-dev --optimize

# Filament ne servira svoj CSS/JS iz vendor/ nego ocekuje da su KOPIRANI u `public/`. Bez ovoga
# oba panela (/practice i /platform) u produkciji vracaju potpuno NESTILIZOVAN HTML — polja bez
# okvira, dugmad kao goli linkovi, meni kao lista. Lokalno se ne primijeti jer `composer install`
# okida `filament:assets` kroz `post-autoload-dump`, a produkcijska slika taj put ne prolazi
# (`--no-scripts` u vendor koraku). Ide u build, ne u entrypoint: izlaz je statican i ne zavisi
# ni od jedne env varijable.
RUN php artisan filament:assets

FROM base

WORKDIR /app

# Produkcijski kod sloj — u lokalnom `docker compose up` dev bind mount (`./:/app` iz
# docker-compose.yml) ga u potpunosti prekriva, pa je ovdje bezopasan; u produkciji (Coolify, bez
# bind mounta) je ovo JEDINI izvor koda i zavisnosti u slici. `.dockerignore` iskljucuje `.env`,
# `.git`, `vendor/`, `node_modules/` iz build konteksta (tajne se nikad ne peku u sliku).
COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build

# `.dockerignore` NAMJERNO iskljucuje sadrzaj storage/framework/* i storage/logs (runtime smece
# ne pripada build kontekstu), ali Laravel te direktorije mora ZATECI — sam ih ne kreira i puca
# sa "Please provide a valid cache path" na prvom renderovanju Blade sablona. Bez ovog mkdir-a
# slika se uredno izgradi, a aplikacija vrati 500 na svaki zahtjev.
RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/app/private \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# Ulazna tacka pravi cache konfiguracije/ruta/pogleda pri STARTU kontejnera, ne pri buildu:
# env varijable stizu iz Coolify-ja tek na runtime, pa bi `config:cache` u build koraku zapekao
# prazne vrijednosti. Skripta na kraju predaje kontrolu originalnom frankenphp entrypointu, pa
# `command:` override-i iz docker-compose.prod.yml (horizon, schedule:work) rade nepromijenjeno.
COPY docker/entrypoint.sh /usr/local/bin/termini-entrypoint
# Produkcijski PHP (opcache, memory_limit, bez display_errors). conf.d se ucitava poslije
# docker-php-ext-opcache.ini, pa ove vrijednosti pobjeduju.
COPY docker/php-production.ini /usr/local/etc/php/conf.d/zz-termini-production.ini
RUN chmod +x /usr/local/bin/termini-entrypoint
ENTRYPOINT ["termini-entrypoint"]
CMD ["--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
