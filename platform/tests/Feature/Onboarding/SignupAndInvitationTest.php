<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Onboarding\SignupService;
use App\Domain\Onboarding\StaffInvitationService;
use App\Filament\Practice\Pages\Team;
use App\Livewire\Onboarding\AcceptStaffInvitation;
use App\Livewire\Onboarding\PatientSignup;
use App\Livewire\Onboarding\PracticeSignup;
use App\Mail\SignupMail;
use App\Mail\StaffInvitationMail;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PatientIdentity;
use App\Models\PendingSignup;
use App\Models\Provider;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Samostalna registracija ordinacije i pacijenta (nalog tek po potvrdi emaila) i pozivnice u tim.
 */
final class SignupAndInvitationTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    /** Sinteticka testna lozinka (dovoljno duga za pravilo od 10 znakova). */
    private static function pw(int $n = 1): string
    {
        return str_repeat('ab', 6).$n;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('signup:127.0.0.1');
    }

    public function test_practice_signup_creates_nothing_until_email_is_confirmed(): void
    {
        $email = 'nova-'.Str::random(6).'@test.test';
        $token = null;

        Livewire::test(PracticeSignup::class)
            ->set('practice_name', 'Ordinacija Osmijeh')
            ->set('city', 'Mostar')
            ->set('country_code', 'BA')
            ->set('owner_name', 'Amina Hodžić')
            ->set('email', $email)
            ->set('password', self::pw(1))
            ->set('is_dentist', true)
            ->set('terms', true)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertFalse(User::query()->where('email', $email)->exists(), 'nalog ne postoji prije potvrde');
        Mail::assertSent(SignupMail::class, function (SignupMail $mail) use (&$token): bool {
            preg_match('#/registracija/potvrda/([A-Za-z0-9]+)#', (string) $mail->url, $m);
            $token = $m[1] ?? null;

            return $mail->kind === 'practice' && $token !== null;
        });

        // GET (npr. skener linkova) ne trosi token.
        $this->get('/registracija/potvrda/'.$token)->assertOk()->assertSee(__('signup.verify_submit'));
        $this->assertNull(PendingSignup::query()->where('email', $email)->sole()->consumed_at);

        $this->post('/registracija/potvrda/'.$token)->assertRedirect('/practice');

        $user = User::query()->where('email', $email)->sole();
        $this->assertSame($user->id, Auth::id());
        $this->assertTrue(Hash::check(self::pw(1), (string) $user->password_hash));

        $membership = OrganizationMembership::query()->where('user_id', $user->id)->where('role', Role::OwnerAdmin->value)->sole();
        $org = Organization::query()->findOrFail($membership->organization_id);
        $this->assertSame('pending', $org->status);
        $this->assertSame('Ordinacija Osmijeh', $org->public_name);

        app(TenantContext::class)->runFor($org->id, function () use ($org, $user): void {
            $location = Location::query()->where('organization_id', $org->id)->sole();
            $this->assertFalse((bool) $location->public_listed, 'javni profil tek nakon provjere');
            $this->assertSame('Mostar', $location->city);
            $subscription = Subscription::query()->where('organization_id', $org->id)->sole();
            $this->assertSame('start', $subscription->plan_code);
            $period = $subscription->current_period;
            $this->assertNotNull($period?->start);
            $this->assertNotNull($period->end);
            $this->assertSame(30, (int) round($period->start->diffInDays($period->end)));
            $this->assertNotNull(Provider::query()->where('user_id', $user->id)->first(), 'vlasnik koji je stomatolog dobija profil');
        });

        // Token se koristi jednom.
        Auth::logout();
        $this->post('/registracija/potvrda/'.$token)->assertOk()->assertSee(__('signup.verify_invalid'));
    }

    public function test_existing_email_gets_login_hint_and_no_signup_record(): void
    {
        $user = User::create(['email' => 'postoji-'.Str::random(5).'@test.test', 'password_hash' => Hash::make('x'), 'locale' => 'bs']);

        app(SignupService::class)->requestPatient(['name' => 'Neko', 'email' => (string) $user->email, 'password' => self::pw(1)], 'bs');

        Mail::assertSent(SignupMail::class, fn (SignupMail $m): bool => $m->url === null);
        $this->assertFalse(PendingSignup::query()->where('email', $user->email)->exists());
    }

    public function test_patient_signup_creates_portal_identity_after_confirmation(): void
    {
        $email = 'pacijent-'.Str::random(6).'@test.test';
        $form = Livewire::test(PatientSignup::class);
        $form->set('name', 'Lejla Pacijent');
        $form->set('email', $email);
        $form->set('password', self::pw(1));
        $form->set('terms', true);
        $form->call('submit');
        $form->assertSet('sent', true);

        // Dokaz pristanka (docs/LEGAL.md): verzija paketa dokumenata i vrijeme su u šifrovanom payloadu.
        $payload = (array) json_decode((string) EncryptedBinary::decrypt(PendingSignup::query()->where('email', $email)->sole()->payload_enc), true);
        $this->assertSame(config('legal.version'), $payload['terms_version']);
        $this->assertNotEmpty($payload['terms_accepted_at']);

        $url = null;
        Mail::assertSent(SignupMail::class, function (SignupMail $m) use (&$url): bool {
            $url = $m->url;

            return true;
        });
        $this->post((string) $url)->assertRedirect(route('patient.portal'));

        $user = User::query()->where('email', $email)->sole();
        $this->assertTrue(PatientIdentity::query()->where('user_id', $user->id)->exists());
        $this->assertFalse(OrganizationMembership::query()->where('user_id', $user->id)->exists());
    }

    public function test_honeypot_and_missing_terms_do_not_send(): void
    {
        Livewire::test(PatientSignup::class)
            ->set('name', 'Bot')->set('email', 'bot@test.test')->set('password', self::pw(1))->set('terms', false)
            ->call('submit')->assertHasErrors(['terms']);

        Livewire::test(PatientSignup::class)
            ->set('name', 'Bot')->set('email', 'bot2@test.test')->set('password', self::pw(1))->set('terms', true)->set('website', 'http://spam')
            ->call('submit')->assertSet('sent', true);

        Mail::assertNothingSent();
    }

    public function test_owner_invites_dentist_who_joins_with_profile(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        Filament::setCurrentPanel(Filament::getPanel('practice'));

        $email = 'doktor-'.Str::random(6).'@test.test';
        Livewire::test(Team::class)
            ->callAction('invite', ['email' => $email, 'role' => 'dentist', 'display_name' => 'dr Emir Test'])
            ->assertNotified();

        $url = null;
        Mail::assertSent(StaffInvitationMail::class, function (StaffInvitationMail $m) use (&$url): bool {
            $url = $m->url;

            return true;
        });
        $this->assertSame(1, preg_match('#/pozivnica/([0-9a-f-]{36})/([A-Za-z0-9]+)#', (string) $url, $m));
        $org = $m[1];
        $token = $m[2];
        $this->assertSame($practice['organization']->id, $org);

        Auth::logout();
        app(TenantContext::class)->forget();

        $accept = Livewire::test(AcceptStaffInvitation::class, ['organization' => $org, 'token' => $token]);
        $accept->set('password', self::pw(2));
        $accept->call('accept');
        $accept->assertRedirect('/practice');

        $user = User::query()->where('email', $email)->sole();
        $this->assertTrue(OrganizationMembership::query()->where('user_id', $user->id)->where('organization_id', $org)->where('role', 'dentist')->exists());
        $this->assertSame('dr Emir Test', Provider::query()->where('user_id', $user->id)->sole()->display_name);

        // Iskoristena pozivnica vise ne vazi.
        $this->assertNull(app(StaffInvitationService::class)->findOpen($org, $token));
    }

    public function test_invitation_token_does_not_work_for_another_organization_and_existing_account_must_sign_in(): void
    {
        $a = $this->makeBookablePractice();
        $b = $this->makeBookablePractice();
        $existing = User::create(['email' => 'postojeci-'.Str::random(5).'@test.test', 'password_hash' => Hash::make('x'), 'locale' => 'bs']);
        $this->actAs($a);

        app(StaffInvitationService::class)->invite($a['organization']->id, (string) $existing->email, Role::Reception, null, $a['user']);
        $token = null;
        Mail::assertSent(StaffInvitationMail::class, function (StaffInvitationMail $m) use (&$token): bool {
            preg_match('#/pozivnica/[0-9a-f-]{36}/([A-Za-z0-9]+)#', $m->url, $x);
            $token = $x[1] ?? null;

            return true;
        });
        app(TenantContext::class)->forget();
        Auth::logout();

        $this->assertNull(app(StaffInvitationService::class)->findOpen($b['organization']->id, (string) $token), 'token iz ordinacije A ne vrijedi za B');

        // Postojeci nalog se ne moze preuzeti postavljanjem lozinke.
        $accept = Livewire::test(AcceptStaffInvitation::class, ['organization' => $a['organization']->id, 'token' => (string) $token]);
        $accept->assertSee(__('signup.invite_login_first'));
        $accept->set('password', self::pw(3));
        $accept->call('accept');
        $accept->assertSet('error', __('signup.invite_error_login_required'));

        $this->assertTrue(Hash::check('x', (string) $existing->refresh()->password_hash));
        $this->assertFalse(OrganizationMembership::query()->where('user_id', $existing->id)->exists());
    }

    public function test_only_owner_sees_team_page(): void
    {
        $owner = $this->makeBookablePractice();
        $this->actAs($owner);
        $this->assertTrue(Team::canAccess());

        $reception = $this->makeBookablePractice(Role::Reception);
        $this->actAs($reception);
        $this->assertFalse(Team::canAccess());
    }
}
