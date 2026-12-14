<?php

use App\Http\Middleware\AuditRequest;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\RequireTenant;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetCacheControlHeader;
use App\Http\Middleware\SetUiLocale;
use App\Http\Middleware\VideoEmbedCsp;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // NEMA `health: '/up'`: registrovao je istu `/up` putanju koju vec drzi `routes/api.php`
        // -> App\Http\Controllers\HealthController. Dvije rute nad istim URI-jem su tiha zamka —
        // odgovara ona registrovana kasnije, pa izmjena "one druge" nema nikakav vidljiv efekat.
        // contracts/openapi.yaml putanje (npr. /public/practices) su bez /api prefiksa —
        // apiPrefix prazan string da routes/api.php odgovara ugovoru bukvalno.
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // BEZ ovoga se SVI rate limiteri po IP-u sruse u JEDAN globalni bucket. Produkcija je iza
        // reverse proxyja (Coolify/Traefik terminuje TLS, docker-compose.prod.yml izlaze samo
        // `expose: ["80"]` internoj mrezi), pa je REMOTE_ADDR uvijek IP proxyja — identican za
        // svaki zahtjev sa interneta. Posljedice bez trustProxies:
        //   - 5 neuspjelih Filament login pokusaja zaklju
        //     cava SVO osoblje u SVIM ordinacijama (jedan zajednicki kljuc);
        //   - 120 zahtjeva/min na /public/emergency/nearby gasi hitno rutiranje za cijeli
        //     internet (AGENTS.md pravilo 8 — hitni kontakt ne smije biti za prijavom);
        //   - legitimni Monri/Skrill callbackovi dobijaju 429 i placanja ostaju `pending`;
        //   - $request->secure() je uvijek false jer se X-Forwarded-Proto ignorise.
        // '*' je ispravno ovdje: port 80 nije javno objavljen, do njega dolazi samo Coolify-ev
        // proxy preko interne Docker mreze, pa nema puta kojim bi klijent sam postavio
        // X-Forwarded-For. Ako se topologija promijeni (direktno izlozen port), ovo MORA postati
        // eksplicitna CIDR lista.
        $middleware->trustProxies(at: '*');

        // Host header se prihvata samo za domen iz APP_URL (nadjitermin.com) i www; u ostalim okruzenjima (local, testing)
        // lista je prazna = bez ogranicenja. Sprjecava lazne linkove za reset/potvrdu iz podmetnutog Host zaglavlja.
        $middleware->trustHosts(at: static function (): array {
            if (! app()->isProduction()) {
                return [];
            }

            $host = parse_url((string) config('app.url'), PHP_URL_HOST);

            // Interni hostovi moraju proci: healthcheck kontejnera zove http://127.0.0.1/up, a
            // bez toga dobija 400, kontejner postaje "unhealthy" i proxy ga skida (503 javno).
            // Spolja se do njih ne moze: Coolify proxy rutira samo po javnim domenima.
            $internal = ['localhost', '127\\.0\\.0\\.1'];

            return is_string($host) && $host !== '' ? [preg_quote($host, '/'), preg_quote('www.'.$host, '/'), ...$internal] : [];
        }, subdomains: false);

        // Laravelov `auth` middleware neprijavljenog korisnika salje na `route('login')` — ruta
        // tog IMENA ovdje ne postoji (pacijentska prijava se zove `patient.login-page`, osoblje
        // ide kroz Filament). Bez ovoga svaki neprijavljen pogodak na /pacijent baca
        // RouteNotFoundException i vraca 500 umjesto preusmjerenja na prijavu.
        $middleware->redirectGuestsTo(fn (): string => route('patient.login-page'));
        // Ustav §4: audit mora obuhvatiti CIJELI zahtjev (uključujuci neuspjesan tenant
        // pristup), pa se registruje globalno da omota i "tenant"/"tenant.required" rute
        // middleware (vidi App\Http\Middleware\AuditRequest).
        $middleware->append(AuditRequest::class);
        // Sigurnosna zaglavlja za SVE odgovore (web, api, panel, Livewire).
        $middleware->append(SecurityHeaders::class);

        // tasks.md T1104: UI locale (users.locale → sesija → Accept-Language → sr) za javni
        // frontend i panele — samo "web" grupa, API rute ne renderuju lokalizovan UI.
        $middleware->web(append: SetUiLocale::class);

        // Adds `frame-src https://fast.wistia.net` only on the page that renders a video (docs/HOW-IT-WORKS.md).
        // SecurityHeaders (global) appends its own CSP header; the browser enforces both.
        $middleware->web(append: VideoEmbedCsp::class);

        // tasks.md T004: tenant middleware aliasi za ordinacijske rute.
        // tasks.md T806: eksplicitna keš politika za javne "/public/*" rute.
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'tenant.required' => RequireTenant::class,
            'cache.control' => SetCacheControlHeader::class,
            // Integracioni API biznisa (port iz dental-saas PX-43): api.key:<dozvola>
            'api.key' => AuthenticateApiKey::class,
            // ADR-0018: Laravel 11+ NE registruje Sanctumove middleware aliase automatski (u
            // starijim verzijama je to radio Kernel::$middlewareAliases). Bez ovoga
            // `abilities:staff` u routes/staff.php baca "Target class [abilities] does not
            // exist" — a to je jedina provjera koja razdvaja token osoblja od tokena pacijenta
            // PRIJE nego zahtjev dodje do policy sloja, pa ne smije tiho izostati.
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Sentry error tracking (T704). No-op dok SENTRY_DSN nije postavljen (config/sentry.php),
        // pa lokalni rad i CI ne salju nista. send_default_pii je ISKLJUCEN — vidi config
        // komentar (AGENTS.md pravilo 7: nikakav klinicki sadrzaj ni licni podatak u treci
        // sistem za logove).
        Integration::handles($exceptions);
    })->create();
