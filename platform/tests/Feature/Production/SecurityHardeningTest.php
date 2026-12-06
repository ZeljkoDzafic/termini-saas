<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use App\Domain\Identity\PatientOtpService;
use App\Mail\PatientOtpCodeMail;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use ReflectionProperty;
use Tests\TestCase;

/**
 * Regresioni testovi za nalaze internog security reviewa (2026-08-04). Bez ovih testova su
 * popravke samo trenutno stanje koda — svaki nalaz je klasa greske koja se lako vrati:
 *
 *  1. Nepovjereni proxy — svi rate limiteri po IP-u se sruse u JEDAN bucket (5 login pokusaja
 *     zaklju cava svo osoblje u svim ordinacijama; 120 zahtjeva gasi hitno rutiranje za cijeli
 *     internet, AGENTS.md pravilo 8).
 *  2. `POST /patient/login` bez throttlea — neogranicen brute force nad ISTOM `users` tabelom
 *     kojom se prijavljuje osoblje, cime se Filamentov limit 5/min obesmisljava.
 *  3. OTP bez brojaca pokusaja — drugi faktor se svede na kasnjenje umjesto barijere.
 *  4. `SESSION_SECURE_COOKIE` bez `true` defaulta — sesijski cookie ide i preko cistog HTTP-a.
 */
final class SecurityHardeningTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Nalaz 1. Ne testira se `$request->ip()` direktno (u testu nema stvarnog proxyja) nego
     * ugovor: aplikacija MORA vjerovati proxyju, jer je produkcija iza Traefika i bez toga je
     * REMOTE_ADDR identican za svaki zahtjev sa interneta.
     */
    public function test_application_trusts_reverse_proxy_headers(): void
    {
        // `bootstrap/app.php` -> trustProxies() poziva TrustProxies::at(), koja upisuje u staticku
        // $alwaysTrustProxies. Provjerava se TA konfiguracija, ne ponasanje middleware-a (to je
        // Laravelov posao): Symfony::getTrustedProxies() je prazan u testu jer middleware stek ne
        // prolazi kroz Request::create(), pa bi asertacija na njemu bila lazno crvena.
        $reflection = new ReflectionProperty(TrustProxies::class, 'alwaysTrustProxies');
        $configured = $reflection->getValue();

        $this->assertNotNull(
            $configured,
            'Nijedan proxy nije vjerovan — svi IP rate limiteri se ruse u JEDAN bucket: 5 login '
            .'pokusaja zaklju cava svo osoblje, a 120 zahtjeva gasi hitno rutiranje za cijeli '
            .'internet (AGENTS.md pravilo 8). Vidi bootstrap/app.php trustProxies().',
        );

        // Dokaz da konfiguracija stvarno daje forwarded IP: middleware se poziva rucno nad
        // zahtjevom koji imitira Coolify/Traefik topologiju.
        $request = Request::create('http://app.test/public/practices', 'GET', server: [
            'REMOTE_ADDR' => '10.0.0.5',             // Traefik u internoj Docker mrezi
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',  // stvarni klijent
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        (new TrustProxies)->handle($request, static fn (Request $handled): Response => new Response);

        $this->assertSame('203.0.113.7', $request->ip(), 'X-Forwarded-For se ignorise.');
        $this->assertTrue($request->secure(), 'X-Forwarded-Proto se ignorise, $request->secure() je lazno false.');
    }

    /**
     * Nalaz 4. Sesijski cookie bez Secure atributa se salje i preko cistog HTTP-a — napadac na
     * istoj mrezi preuzme sesiju stomatologa jednim <img src="http://..."> na plaintext stranici.
     */
    public function test_session_cookie_is_secure_by_default(): void
    {
        // config/session.php default; lokalni .env ga smije ugasiti, ali izostavljena varijabla
        // u produkciji NE SMIJE znaciti nesiguran cookie.
        // Provjerava se DEFAULT iz config/session.php, bez SESSION_SECURE_COOKIE u okruzenju:
        // lokalni .env (i .env.example) ga namjerno gase za http://localhost, pa citanje vec
        // ucitanog config('session.secure') nije mjerilo default, nego lokalni .env (PX-08).
        $saved = [getenv('SESSION_SECURE_COOKIE'), $_ENV['SESSION_SECURE_COOKIE'] ?? null, $_SERVER['SESSION_SECURE_COOKIE'] ?? null];
        putenv('SESSION_SECURE_COOKIE');
        unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);

        try {
            /** @var array<string, mixed> $sessionConfig */
            $sessionConfig = require config_path('session.php');
        } finally {
            if (is_string($saved[0])) {
                putenv('SESSION_SECURE_COOKIE='.$saved[0]);
            }
            if ($saved[1] !== null) {
                $_ENV['SESSION_SECURE_COOKIE'] = $saved[1];
            }
            if ($saved[2] !== null) {
                $_SERVER['SESSION_SECURE_COOKIE'] = $saved[2];
            }
        }

        $this->assertTrue(
            (bool) $sessionConfig['secure'],
            'session.secure nije true po defaultu — zdravstveni podaci ne smiju visiti o env varijabli.',
        );
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }

    /**
     * Nalaz 2. Kljuc limitera mora ukljucivati I email I IP: kljuc po samom IP-u dozvoljava da
     * jedan napadac zakljuca tudji nalog (i cijelu ordinaciju iza NAT-a), a kljuc po samom
     * emailu dozvoljava distribuiran napad.
     */
    public function test_patient_login_limiter_keys_by_email_and_ip(): void
    {
        $limiter = RateLimiter::limiter('patient-login');

        $this->assertNotNull($limiter, 'Limiter "patient-login" nije registrovan (routes/web.php ga koristi).');

        /** @var Limit $limit */
        $limit = $limiter(Request::create('/patient/login', 'POST', ['email' => 'Dentist@Test.TEST'], server: [
            'REMOTE_ADDR' => '203.0.113.9',
        ]));

        $this->assertSame(5, $limit->maxAttempts);

        /** @var string $key Limit::$key je netipizirano polje (mixed u stubu), stvarno uvijek string */
        $key = $limit->key;
        $this->assertStringContainsString('dentist@test.test', $key, 'Email nije u kljucu (ili nije normalizovan).');
        $this->assertStringContainsString('203.0.113.9', $key, 'IP nije u kljucu.');

        // Dva razlicita emaila sa istog IP-a MORAJU imati razlicite kljuceve.
        /** @var Limit $other */
        $other = $limiter(Request::create('/patient/login', 'POST', ['email' => 'drugi@test.test'], server: [
            'REMOTE_ADDR' => '203.0.113.9',
        ]));

        $this->assertNotSame($limit->key, $other->key);
    }

    /**
     * Nalaz 3, glavni dokaz: kod se PONISTAVA nakon 5 neuspjelih pokusaja, ne samo odbija. Bez
     * toga napadac koji je dosao do lozinke pogadja 10^6 prostor, a kad TTL istekne zatrazi novi
     * kod i nastavi — rate limit bi samo produzavao vrijeme.
     */
    public function test_otp_code_is_invalidated_after_five_wrong_attempts(): void
    {
        Mail::fake();

        $user = User::create([
            'email' => 'otp-brute@test.test',
            'password_hash' => Hash::make('lozinka123'),
            'locale' => 'bs',
            'mfa_required' => true,
        ]);

        $service = app(PatientOtpService::class);
        $service->issue($user);

        $code = $this->issuedCode();

        // Pet promasaja — kod se ponistava na petom.
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->assertFalse($service->verify($user, '000000'), "Pokusaj {$attempt} nije odbijen.");
        }

        // ISPRAVAN kod vise ne prolazi: napadac je izgubio sve, pacijent trazi novi kod.
        $this->assertFalse(
            $service->verify($user, $code),
            'Kod je prezivio 5 promasaja — brojac pokusaja ne ponistava kod (fail-open).',
        );
    }

    /**
     * Nalaz 3, druga strana: brojac ne smije kazniti legitimnog pacijenta koji pogrijesi jednom.
     * Ovo je test koji hvata preagresivnu ispravku (npr. skracivanje TTL-a na neuspjeh).
     */
    public function test_wrong_attempt_below_limit_does_not_invalidate_code(): void
    {
        Mail::fake();

        $user = User::create([
            'email' => 'otp-jedna-greska@test.test',
            'password_hash' => Hash::make('lozinka123'),
            'locale' => 'bs',
            'mfa_required' => true,
        ]);

        $service = app(PatientOtpService::class);
        $service->issue($user);
        $code = $this->issuedCode();

        $this->assertFalse($service->verify($user, '000000'));
        $this->assertTrue($service->verify($user, $code), 'Jedan promasaj je ponistio kod — legitiman tok pokvaren.');
    }

    /**
     * Novi kod resetuje brojac — pacijent koji je iscrpio pokusaje mora moci nastaviti.
     */
    public function test_reissuing_code_resets_attempt_counter(): void
    {
        Mail::fake();

        $user = User::create([
            'email' => 'otp-reset@test.test',
            'password_hash' => Hash::make('lozinka123'),
            'locale' => 'bs',
            'mfa_required' => true,
        ]);

        $service = app(PatientOtpService::class);
        $service->issue($user);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $service->verify($user, '000000');
        }

        $service->issue($user);
        $freshCode = $this->issuedCode();

        $this->assertTrue($service->verify($user, $freshCode), 'Novi kod nije resetovao brojac.');
    }

    /**
     * Sirovi kod postoji samo u poslanom mailu (u Cache-u je hash) — isti obrazac kao
     * PatientAuthTest, izdvojen da se ne duplira u cetiri testa.
     */
    private function issuedCode(): string
    {
        $code = null;

        Mail::assertSent(PatientOtpCodeMail::class, function (PatientOtpCodeMail $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $this->assertIsString($code);

        return $code;
    }
}
