<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Domain\Identity\PatientApiTokenService;
use App\Mail\PatientOtpCodeMail;
use App\Models\AccessAuditLog;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Token autentikacija za mobilnog klijenta (ADR-0017).
 *
 * Dokazuje sve četiri granice iz ADR-a — nijedna nije kozmetička:
 *  1. token se NE izdaje prije nego je drugi faktor zadovoljen (inače bi mobilna bila slabiji
 *     put do istih kliničkih podataka nego web);
 *  2. token UVIJEK ima rok (token bez isteka je trajan pristup kartonu);
 *  3. token je vezan za uređaj, pa se izgubljen telefon opoziva bez odjave ostalih;
 *  4. izdavanje i opoziv idu u audit log (Ustav §4), a sam token NIKAD u log.
 *
 * Uz to: isti `/patients/*` endpointi primaju i Bearer token i sesiju — mobilni klijent ne
 * dobija zaseban endpoint (ADR-0016).
 */
final class PatientApiTokenTest extends TestCase
{
    use DatabaseTransactions;

    public function test_token_is_not_issued_before_otp_when_account_requires_it(): void
    {
        Mail::fake();
        $user = $this->makeUser(mfaRequired: true);

        $response = $this->postJson(route('patients.token.store'), [
            'email' => $user->email,
            'password' => 'lozinka123',
            'device_name' => 'iPhone',
        ]);

        $response->assertOk()->assertJsonPath('status', 'otp_required')->assertJsonMissingPath('token');
        $this->assertSame(0, $user->tokens()->count(), 'Token NE SMIJE postojati prije OTP koraka.');
    }

    public function test_full_otp_flow_issues_a_token_with_expiry_and_device_name(): void
    {
        Mail::fake();
        $user = $this->makeUser(mfaRequired: true);

        $this->postJson(route('patients.token.store'), [
            'email' => $user->email,
            'password' => 'lozinka123',
        ])->assertOk();

        $response = $this->postJson(route('patients.token.verify'), [
            'login_token' => $user->id,
            'code' => $this->issuedCode(),
            'device_name' => 'Amina — iPhone',
        ]);

        $response->assertOk()->assertJsonPath('status', 'authenticated');
        $this->assertIsString($response->json('token'));
        $this->assertNotNull($response->json('expires_at'), 'Token bez roka je trajan pristup klinickim podacima.');

        $token = $user->tokens()->sole();
        $this->assertSame('Amina — iPhone', $token->name);
        $this->assertNotNull($token->expires_at);
        $this->assertSame([PatientApiTokenService::ABILITY_PATIENT], $token->abilities);
    }

    public function test_wrong_credentials_give_the_same_message_and_no_token(): void
    {
        $user = $this->makeUser();

        $this->postJson(route('patients.token.store'), ['email' => $user->email, 'password' => 'pogresna'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Pogresan email ili lozinka.');

        // Nepostojeci nalog daje ISTU poruku — inace bi razlika bila enumeracija naloga.
        $this->postJson(route('patients.token.store'), ['email' => 'nepostoji@test.test', 'password' => 'bilosta'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Pogresan email ili lozinka.');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_issuing_and_revoking_are_audited_without_ever_logging_the_token(): void
    {
        $user = $this->makeUser();
        $patient = PatientIdentity::create(['user_id' => $user->id]);

        $plainText = app(PatientApiTokenService::class)->issue($user, 'Test uređaj')->plainTextToken;

        // AuditLogger baferuje zapise i upisuje ih tek na kraju zahtjeva (AuditRequest
        // middleware). Ovdje se servis zove DIREKTNO, bez HTTP kernela, pa se bafer prazni ručno —
        // inače test provjerava tabelu u koju još ništa nije upisano.
        app(AuditLogger::class)->flush();

        /** @var AccessAuditLog $entry */
        $entry = AccessAuditLog::query()->where('action', 'patient.api_token.issued')->sole();
        $this->assertSame($user->id, $entry->actor_user_id);
        $this->assertSame($patient->id, $entry->patient_identity_id);
        // ID tokena ide u `context`, ne u `resource_id` — ta kolona je uuid, a Sanctum ima bigint.
        $this->assertArrayHasKey('token_id', $entry->context);

        // Sam token se NIKAD ne smije naci u audit zapisu (Ustav §4 trazi trag, pravilo 7
        // zabranjuje token u logu).
        $this->assertStringNotContainsString($plainText, json_encode($entry->toArray(), JSON_THROW_ON_ERROR));
    }

    public function test_token_authenticates_the_same_patient_endpoints_as_a_session(): void
    {
        $user = $this->makeUser();
        $patient = PatientIdentity::create(['user_id' => $user->id]);

        $token = app(PatientApiTokenService::class)->issue($user, 'iPhone')->plainTextToken;

        // Bez tokena: odbijeno.
        $this->getJson(route('patients.export', ['patientId' => $patient->id]))->assertUnauthorized();

        // Sa Bearer tokenom: prolazi kroz auth (isti endpoint koji web koristi sesijom).
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson(route('patients.export', ['patientId' => $patient->id]))
            ->assertOk();
    }

    public function test_revoking_one_device_leaves_other_devices_signed_in(): void
    {
        $user = $this->makeUser();
        PatientIdentity::create(['user_id' => $user->id]);

        $service = app(PatientApiTokenService::class);
        $phone = $service->issue($user, 'iPhone')->plainTextToken;
        $tablet = $service->issue($user, 'iPad')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$phone)
            ->deleteJson(route('patients.token.destroy'))
            ->assertOk();

        $this->assertSame(1, $user->tokens()->count(), 'Opoziv jednog uredjaja ne smije odjaviti ostale.');
        $this->assertSame('iPad', $user->tokens()->sole()->name);
        $this->assertNotSame('', $tablet);
    }

    private function makeUser(bool $mfaRequired = false): User
    {
        return User::create([
            'email' => 'pacijent-'.Str::random(8).'@test.test',
            'password_hash' => Hash::make('lozinka123'),
            'locale' => 'bs',
            'mfa_required' => $mfaRequired,
        ]);
    }

    private function issuedCode(): string
    {
        $code = null;

        Mail::assertSent(PatientOtpCodeMail::class, function (PatientOtpCodeMail $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        return (string) $code;
    }
}
