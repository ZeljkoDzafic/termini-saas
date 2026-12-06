<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Mail\PatientOtpCodeMail;
use App\Mail\Transport\BrevoApiTransport;
use App\Mail\Transport\MailchimpTransactionalApiTransport;
use App\Mail\Transport\MailgunApiTransport;
use App\Mail\Transport\SendGridApiTransport;
use App\Providers\MailTransportServiceProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\TestCase;

/**
 * E-mail kao multi-provider: `MAIL_MAILER` (tj. `mail.default`) je jedini prekidac, kod se ne
 * mijenja. Testira cetiri sopstvena HTTP-API transporta iz `app/Mail/Transport/` — SendGrid, Brevo,
 * Mailchimp Transactional (Mandrill) i Mailgun — jer nijedan od njih nema Symfony bridge u
 * `vendor/` (detalji u docblocku App\Providers\MailTransportServiceProvider).
 *
 * Zasto `Http::preventStrayRequests()`: bez njega bi pogresno sastavljen URL prosao kroz `Http::fake()`
 * kao "nesto je poslato" i test bi bio zelen dok kod salje na nepostojeci endpoint. Sa njim, svaki
 * zahtjev koji ne pogodi tacno navedeni URL obara test.
 *
 * Zasto provider registrujem rucno u setUp(): `Mail::extend()` zivi u
 * App\Providers\MailTransportServiceProvider, koji mora biti u `bootstrap/providers.php`. Rucna
 * registracija ovdje cini test nezavisnim od tog fajla — ako integraciona linija ikad ispadne iz
 * `bootstrap/providers.php`, ovi testovi i dalje prolaze, ali aplikacija ne radi, pa je
 * test_default_smtp_mailer_still_resolves_without_custom_transports svjesno jedini koji dokazuje
 * da nativni put nije pokvaren.
 */
final class MailProviderTest extends TestCase
{
    private const SENDGRID_KEY = 'SG.test-only-sendgrid-key';

    private const BREVO_KEY = 'xkeysib-test-only-brevo-key';

    private const MAILCHIMP_KEY = 'md-test-only-mandrill-key';

    private const MAILGUN_KEY = 'key-test-only-mailgun-key';

    private const MAILGUN_DOMAIN = 'mg.dentalhub.test';

    private const RECIPIENT = 'pacijent@dentalhub.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->register(MailTransportServiceProvider::class);

        Config::set('mail.mailers.sendgrid.key', self::SENDGRID_KEY);
        Config::set('mail.mailers.sendgrid.endpoint', 'https://api.sendgrid.com');
        Config::set('mail.mailers.brevo.key', self::BREVO_KEY);
        Config::set('mail.mailers.brevo.endpoint', 'https://api.brevo.com');
        Config::set('mail.mailers.mailchimp.key', self::MAILCHIMP_KEY);
        Config::set('mail.mailers.mailchimp.endpoint', 'https://mandrillapp.com');
        Config::set('mail.mailers.mailgun.key', self::MAILGUN_KEY);
        Config::set('mail.mailers.mailgun.domain', self::MAILGUN_DOMAIN);
        Config::set('mail.mailers.mailgun.endpoint', 'api.eu.mailgun.net');

        // Mailer instance su kesirane po imenu unutar MailManager-a; bez ovoga bi promjena
        // konfiguracije u jednom testu mogla biti prekrivena instancom iz prethodnog resolve-a.
        Mail::forgetMailers();
    }

    public function test_sendgrid_transport_posts_to_official_endpoint_with_bearer_token(): void
    {
        Http::fake(['https://api.sendgrid.com/*' => Http::response('', 202, ['X-Message-Id' => 'sg-test-1'])]);
        Http::preventStrayRequests();

        Mail::driver('sendgrid')->send($this->mailable('123456'));

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->url() === 'https://api.sendgrid.com/v3/mail/send'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer '.self::SENDGRID_KEY)
                && Arr::get($data, 'personalizations.0.to.0.email') === self::RECIPIENT
                && Arr::get($data, 'subject') === 'Vas verifikacioni kod';
        });
    }

    public function test_brevo_transport_posts_to_official_endpoint_with_api_key_header(): void
    {
        Http::fake(['https://api.brevo.com/*' => Http::response(['messageId' => '<brevo-test-1>'], 201)]);
        Http::preventStrayRequests();

        Mail::driver('brevo')->send($this->mailable('123456'));

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request->method() === 'POST'
                // Brevo koristi sopstveno zaglavlje, ne Bearer — pa se eksplicitno provjerava i
                // da Authorization NIJE poslat (pogresan header je 401 u produkciji).
                && $request->hasHeader('api-key', self::BREVO_KEY)
                && $request->hasHeader('Authorization') === false
                && Arr::get($data, 'to.0.email') === self::RECIPIENT
                && Arr::get($data, 'htmlContent') !== null;
        });
    }

    public function test_mailchimp_transactional_transport_sends_key_in_request_body(): void
    {
        Http::fake([
            'https://mandrillapp.com/*' => Http::response([
                ['email' => self::RECIPIENT, 'status' => 'sent', '_id' => 'mandrill-test-1'],
            ], 200),
        ]);
        Http::preventStrayRequests();

        Mail::driver('mailchimp')->send($this->mailable('123456'));

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->url() === 'https://mandrillapp.com/api/1.0/messages/send.json'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization') === false
                && Arr::get($data, 'key') === self::MAILCHIMP_KEY
                && Arr::get($data, 'message.to.0.email') === self::RECIPIENT
                && Arr::get($data, 'message.to.0.type') === 'to';
        });
    }

    public function test_mailgun_transport_posts_mime_message_with_basic_auth(): void
    {
        Http::fake([
            'https://api.eu.mailgun.net/*' => Http::response(['id' => '<mailgun-test-1>', 'message' => 'Queued'], 200),
        ]);
        Http::preventStrayRequests();

        Mail::driver('mailgun')->send($this->mailable('123456'));

        $expectedAuth = 'Basic '.base64_encode('api:'.self::MAILGUN_KEY);

        Http::assertSent(function (Request $request) use ($expectedAuth): bool {
            return $request->url() === 'https://api.eu.mailgun.net/v3/'.self::MAILGUN_DOMAIN.'/messages.mime'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', $expectedAuth)
                && $request->isMultipart()
                && $request->hasFile('message');
        });
    }

    public function test_mail_default_config_value_selects_the_transport(): void
    {
        // Ovo je sustina zadatka: promjena JEDNE vrijednosti (MAIL_MAILER -> mail.default) mijenja
        // transport, bez ijedne izmjene u kodu.
        $this->assertInstanceOf(SendGridApiTransport::class, $this->transportForDefaultMailer('sendgrid'));
        $this->assertInstanceOf(BrevoApiTransport::class, $this->transportForDefaultMailer('brevo'));
        $this->assertInstanceOf(MailchimpTransactionalApiTransport::class, $this->transportForDefaultMailer('mailchimp'));
        $this->assertInstanceOf(MailgunApiTransport::class, $this->transportForDefaultMailer('mailgun'));
    }

    public function test_default_smtp_mailer_still_resolves_without_custom_transports(): void
    {
        // Isti prekidac mora i dalje davati NATIVNI transport za smtp — dodavanje HTTP provajdera
        // ne smije pokvariti put kojim radi Mailpit lokalno i bilo ciji SMTP u produkciji.
        $this->assertInstanceOf(EsmtpTransport::class, $this->transportForDefaultMailer('smtp'));
    }

    public function test_config_change_actually_reaches_the_wire_not_just_the_transport_class(): void
    {
        Http::fake([
            'https://api.brevo.com/*' => Http::response(['messageId' => '<brevo-test-2>'], 201),
        ]);
        Http::preventStrayRequests();

        Config::set('mail.default', 'brevo');

        // Bez ->driver('brevo'): salje se kroz DEFAULT mailer, pa je ovo dokaz da konfiguracija, ne
        // eksplicitan poziv, odlucuje kome poruka ide.
        Mail::send($this->mailable('123456'));

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.brevo.com/v3/smtp/email');
    }

    public function test_message_content_never_reaches_the_application_log(): void
    {
        Http::fake(['https://api.sendgrid.com/*' => Http::response('', 202)]);
        Http::preventStrayRequests();

        // Namjerno neobicna vrijednost umjesto pravih 6 cifara: 6-cifren broj se moze slucajno
        // pojaviti u logu (timestamp, id) i dati lazno pozitivan rezultat. Isti obrazac kao
        // Tests\Feature\Production\LogRedactionTest.
        $secret = 'OTP-TAJNA-'.Str::random(12);

        $newLogContent = $this->captureNewLogContent(function () use ($secret): void {
            Mail::driver('sendgrid')->send($this->mailable($secret));
        });

        $this->assertStringNotContainsString(
            $secret,
            $newLogContent,
            'Sadrzaj e-mail poruke se pojavio u novo-upisanom dijelu aplikacionog loga (AGENTS.md pravilo 7).',
        );
    }

    public function test_provider_error_body_is_not_echoed_into_exception_or_log(): void
    {
        $secret = 'OTP-TAJNA-'.Str::random(12);

        // Provajderi u tijelu greske umiju vratiti djelove poslate poruke. Ovdje se to simulira
        // najgorim slucajem — provajder vraca doslovno sadrzaj poruke — i dokazuje da ni exception
        // poruka ni log ne prenose taj tekst dalje.
        Http::fake([
            'https://api.sendgrid.com/*' => Http::response(
                ['errors' => [['message' => 'Rejected content: '.$secret]]],
                400,
            ),
        ]);
        Http::preventStrayRequests();

        // Namjerno bez `&$caught` kroz closure: PHPStan ne prati mutaciju po referenci kroz closure
        // pa bi assertIsString($caught) bio prijavljen kao uvijek-neistinit (isto obrazlozenje kao
        // u Tests\Feature\Production\LogRedactionTest). Zato se velicina loga mjeri direktno ovdje.
        $logPath = storage_path('logs/laravel.log');
        $offset = $this->logSize($logPath);

        $caught = '';

        try {
            Mail::driver('sendgrid')->send($this->mailable($secret));

            $this->fail('Odbijen zahtjev (HTTP 400) mora baciti TransportException, ne tiho uspjeti.');
        } catch (TransportException $exception) {
            $caught = $exception->getMessage();
        }

        $newLogContent = $this->newlyWrittenLogContent($logPath, $offset);

        $this->assertStringContainsString('sendgrid', $caught);
        $this->assertStringContainsString('400', $caught);
        $this->assertStringNotContainsString($secret, $caught);
        $this->assertStringNotContainsString($secret, $newLogContent);
    }

    public function test_existing_mail_fake_path_for_patient_otp_mail_still_works(): void
    {
        // Regresija za T401: PatientOtpService salje PatientOtpCodeMail kroz Mail facade, a
        // Tests\Feature\Identity\PatientAuthTest se oslanja na Mail::fake() + assertSent. Dodavanje
        // custom transporta ne smije dirati taj put.
        Mail::fake();

        Mail::to(self::RECIPIENT)->send(new PatientOtpCodeMail('654321'));

        Mail::assertSent(
            PatientOtpCodeMail::class,
            fn (PatientOtpCodeMail $mail): bool => $mail->code === '654321'
                && $mail->hasTo(self::RECIPIENT),
        );
    }

    /**
     * Transport koji Laravel razrijesi kad je `mail.default` postavljen na dati mailer.
     *
     * Izdvojeno u metodu, a ne visestruko ponovljen `Mail::driver()->getSymfonyTransport()` izraz:
     * assertInstanceOf SUZAVA tip tog izraza za ostatak metode, pa je svaka sljedeca provjera nad
     * IDENTICNIM izrazom staticki nemoguca (jedan transport ne moze biti i SendGrid i Brevo) — dakle
     * asertacija koja ne dokazuje ono sto tvrdi. Razliciti argumenti daju razlicite izraze, pa svaka
     * provjera ponovo polazi od TransportInterface i stvarno testira rezultat razrjesavanja.
     */
    private function transportForDefaultMailer(string $mailer): TransportInterface
    {
        Config::set('mail.default', $mailer);

        return Mail::driver()->getSymfonyTransport();
    }

    private function mailable(string $code): PatientOtpCodeMail
    {
        $mailable = new PatientOtpCodeMail($code);
        $mailable->to(self::RECIPIENT);

        return $mailable;
    }

    /**
     * Vraca SAMO dio laravel.log-a upisan tokom $action (isti obrazac kao
     * Tests\Feature\Production\LogRedactionTest — cijela istorija loga nije predmet provjere).
     *
     * @param  callable(): void  $action
     */
    private function captureNewLogContent(callable $action): string
    {
        $logPath = storage_path('logs/laravel.log');
        $offset = $this->logSize($logPath);

        $action();

        return $this->newlyWrittenLogContent($logPath, $offset);
    }

    private function logSize(string $logPath): int
    {
        if (! is_file($logPath)) {
            return 0;
        }

        $size = filesize($logPath);

        return $size === false ? 0 : $size;
    }

    private function newlyWrittenLogContent(string $logPath, int $offset): string
    {
        if (! is_file($logPath)) {
            $this->addToAssertionCount(1);

            return '';
        }

        $handle = fopen($logPath, 'rb');
        $this->assertNotFalse($handle);
        fseek($handle, $offset);
        $newContent = stream_get_contents($handle);
        fclose($handle);

        return $newContent === false ? '' : $newContent;
    }
}
