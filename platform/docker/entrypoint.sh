#!/bin/sh
# Ulazna tacka produkcijske slike (Dockerfile ENTRYPOINT). Radi za sva tri servisa iz
# docker-compose.prod.yml — app, worker i scheduler dijele istu sliku i isti env.
#
# Ponasanje kontrolise JEDNA varijabla:
#   APP_PRODUCTION_BOOT — "true" (default): preflight, cekanje baze, storage, cache.
#                         docker-compose.yml (lokalni razvoj) je postavlja na "false", pa dev
#                         put prolazi netaknut: zakesirana konfiguracija bi znacila da izmjena
#                         `platform/.env` nema efekta do restarta kontejnera.
#
# Sta ovdje NIJE i namjerno ne treba biti: `php artisan migrate`. DEPLOYMENT.md § Release gate
# trazi da je migracija KONTROLISAN release korak (Coolify post-deployment command
# `php artisan migrate --force`), ne nesto sto se izvrsi pri svakom restartu kontejnera —
# restart petlja koja pokusava migraciju na svakom crash-u je poznat anti-pattern, a ovdje bi je
# pokretala i tri kontejnera paralelno.
set -e

# Imenuje korak prije izvrsavanja i prijavi ako je pukao — bez ovoga se u Coolify logu vidi samo
# Laravelov stack trace, bez podatka koja je faza boota u pitanju. NE obara boot.
#
# Za korake koji su ISKLJUCIVO optimizacija: aplikacija radi i bez njih, samo sporije. Optimizacija
# koja umije da sprijeci posluzivanje je losa razmjena — kontejner koji ne krene znaci potpun
# ispad, dok kontejner bez zakesiranih pogleda znaci nekoliko milisekundi po zahtjevu. Ako je
# stvar stvarno pokvarena, healthcheck (`curl -f /up`) ce to uhvatiti sam, na osnovu ponasanja
# aplikacije, a ne na osnovu toga da li je jedna artisan komanda vratila nulu.
#
# Greska se svejedno vidi GLASNO u logu i u storage/logs/boot.log — ne gubi se, samo ne gasi app.
opcioni_korak() {
    opis="$1"
    shift
    echo "[entrypoint] ${opis}..."
    if ! "$@"; then
        echo "[entrypoint] UPOZORENJE: korak '${opis}' nije prosao — nastavljam BEZ njega." >&2
        echo "[entrypoint] Aplikacija ce raditi sporije. Popravi ovo, ali ne blokira posluzivanje." >&2
    fi
}

boot_sekvenca() {
    echo "[entrypoint] produkcijski boot ($(date -u '+%Y-%m-%d %H:%M:%S UTC'))"

    # 1) Preflight.
    #
    # Najcesci uzrok da ovih varijabli nema NIJE zaborav u Coolify env editoru, nego to sto
    # compose servis nema `env_file:` sekciju: Coolify pokrece `docker compose --env-file ...`,
    # a taj flag u Dockeru sluzi SAMO za supstituciju varijabli U compose fajlu — ne ubacuje ih
    # u kontejnere. Bez preflighta se to vidi kao dvominutno cekanje baze pa tih izlaz.
    nedostaje=""
    for var in APP_KEY APP_URL DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD; do
        eval "vrijednost=\${$var:-}"
        [ -z "$vrijednost" ] && nedostaje="${nedostaje} ${var}"
    done

    if [ -n "$nedostaje" ]; then
        echo "[entrypoint] GRESKA: nedostaju obavezne env varijable:${nedostaje}" >&2
        echo "[entrypoint] Provjeri: (1) jesu li unesene u Coolify Environment," >&2
        echo "[entrypoint]           (2) ima li compose servis 'env_file' sekciju," >&2
        echo "[entrypoint]           (3) je li DB resurs u istom Coolify projektu/mrezi." >&2
        echo "[entrypoint] Popis svih varijabli: .env.production.example" >&2
        return 1
    fi

    echo "[entrypoint] preflight ok — DB_HOST=${DB_HOST} DB_DATABASE=${DB_DATABASE}"

    # 2) Cekanje baze, do ~120s.
    #
    # Petlja NAMJERNO ispisuje stvarnu PDO poruku, a ne samo "cekam". Bez toga pogresna lozinka,
    # nepostojeca baza, nedostupan host i app na drugoj docker mrezi izgledaju identicno — 60
    # istih redova i nula informacija.
    db_greska() {
        php -r '
            try {
                new PDO(
                    sprintf("pgsql:host=%s;port=%s;dbname=%s", getenv("DB_HOST"), getenv("DB_PORT") ?: "5432", getenv("DB_DATABASE")),
                    getenv("DB_USERNAME"),
                    getenv("DB_PASSWORD"),
                    [PDO::ATTR_TIMEOUT => 3]
                );
                exit(0);
            } catch (Throwable $e) {
                fwrite(STDERR, $e->getMessage());
                exit(1);
            }' 2>&1 >/dev/null
    }

    pokusaj=0
    until poruka=$(db_greska); do
        pokusaj=$((pokusaj + 1))

        if [ "$pokusaj" -eq 1 ] || [ $((pokusaj % 10)) -eq 0 ]; then
            echo "[entrypoint] baza jos ne prima konekcije (${pokusaj}/60): ${poruka}" >&2
        fi

        if [ "$pokusaj" -ge 60 ]; then
            echo "[entrypoint] GRESKA: baza nedostupna nakon ${pokusaj} pokusaja — odustajem" >&2
            echo "[entrypoint] zadnja PDO poruka: ${poruka}" >&2
            echo "[entrypoint] pokusano: host=${DB_HOST} port=${DB_PORT:-5432} baza=${DB_DATABASE} korisnik=${DB_USERNAME}" >&2
            echo "[entrypoint] Kako citati poruku:" >&2
            echo "[entrypoint]   'could not translate host name' -> DB_HOST nije tacan ILI app i baza" >&2
            echo "[entrypoint]      nisu na istoj docker mrezi (Coolify: 'Connect To Predefined Network')" >&2
            echo "[entrypoint]   'Connection refused'             -> host se razrjesava, ali baza ne slusa" >&2
            echo "[entrypoint]   'password authentication failed' -> DB_USERNAME/DB_PASSWORD ne valjaju" >&2
            echo "[entrypoint]   'database ... does not exist'    -> DB_DATABASE ne valja" >&2
            return 1
        fi

        sleep 2
    done

    echo "[entrypoint] baza prima konekcije"

    # 3) Od ove tacke nadalje NIJEDAN korak ne obara boot.
    #
    # Sve ispod je optimizacija: Laravel radi i bez zakesirane konfiguracije, ruta i pogleda —
    # samo ih racuna po zahtjevu. Ranije su ovi koraci bili tvrdi (`|| return 1`), pa je pad bilo
    # koje od pet artisan komandi znacio kontejner koji ne krene, `unhealthy`, i deploy koji stane
    # sa "dependency failed to start" bez ijedne korisne poruke u Coolify logu.
    #
    # Tvrdi ostaju samo preflight i cekanje baze iznad — bez njih aplikacija stvarno ne moze
    # raditi, pa je brz i jasan pad bolji od kontejnera koji servira greske.
    opcioni_korak "storage:link" php artisan storage:link --force

    # Cache-evi se grade na STARTU jer env varijable (DB_*, APP_URL, kljucevi kanala) stizu iz
    # Coolify-ja tek na runtime — `config:cache` u build koraku bi zapekao prazne vrijednosti.
    #
    # Posljedica koju treba znati: kad je config keSiran, Laravel NE ucitava `.env` fajl (bootstrap
    # `LoadEnvironmentVariables` odmah izlazi). U kontejneru to nije problem jer varijable dolaze
    # iz procesnog okruzenja, ne iz fajla, pa ih `env()` i dalje vidi.
    opcioni_korak "config:cache" php artisan config:cache
    opcioni_korak "event:cache" php artisan event:cache
    # Da `route:cache` prolazi nad stvarnim skupom ruta cuva test
    # tests/Feature/Production/RouteCacheabilityTest.php.
    opcioni_korak "route:cache" php artisan route:cache
    opcioni_korak "view:cache" php artisan view:cache
    # Filament 4: bez ovoga panel na svakom zahtjevu skenira app/Filament/** (preko 20 resursa).
    opcioni_korak "filament:cache-components" php artisan filament:cache-components
}

# Direktoriji koje Laravel mora zateci; sam ih ne kreira. U slici ih pravi Dockerfile, ali ovdje
# se ponavlja BEZUSLOVNO jer Coolify persistent storage (ili bilo koji volume montiran preko
# /app/storage) prekrije ono sto je u slici i ostavi prazan direktorij.
mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/app/private \
    storage/app/public \
    storage/logs \
    bootstrap/cache

if [ "${APP_PRODUCTION_BOOT:-true}" = "true" ]; then
    if [ ! -f vendor/autoload.php ]; then
        # Desava se samo kad je preko /app montiran izvorni kod bez `composer install`
        # (lokalni bind mount). Bez ove provjere prvi `php artisan` pukne na
        # "Failed opening required '/app/vendor/autoload.php'" i kontejner ni ne krene.
        echo "[entrypoint] vendor/autoload.php ne postoji — preskacem boot pripremu." >&2
        echo "[entrypoint] Ako je ovo lokalni razvoj: docker compose exec app composer install" >&2
    else
        # `dash` nema pipefail, pa izlazni kod boota putuje kroz fajl. `|| rc=$?` drzi set -e
        # mirnim dok ne procitamo kod i sami odlucimo.
        #
        # Log ide I u fajl na storage volumeu: kad boot padne, orkestrator (Coolify) obrise
        # kontejner prije nego stignes do `docker logs`, a named volume ostane.
        : > /tmp/boot.rc
        {
            rc=0
            boot_sekvenca || rc=$?
            echo "$rc" > /tmp/boot.rc
        } 2>&1 | tee -a storage/logs/boot.log

        rc=$(cat /tmp/boot.rc 2>/dev/null || echo 1)
        if [ "${rc:-1}" -ne 0 ]; then
            echo "[entrypoint] boot pao (kod ${rc}). Cijeli log je u storage volumeu:" >&2
            echo "[entrypoint]   docker run --rm -v <projekat>_app-storage:/s alpine tail -40 /s/logs/boot.log" >&2
            exit "$rc"
        fi
    fi
fi

chown -R www-data:www-data storage bootstrap/cache

# Originalni frankenphp entrypoint: ako prvi argument pocinje sa "-" (nas CMD sa Caddyfile
# konfiguracijom), pretvara ga u `frankenphp run ...`; inace izvrsava komandu kakva jeste, pa
# `command: php artisan horizon` i `command: php artisan schedule:work` prolaze netaknuti.
exec docker-php-entrypoint "$@"
