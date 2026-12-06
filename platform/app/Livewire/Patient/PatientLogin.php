<?php

declare(strict_types=1);

namespace App\Livewire\Patient;

use App\Domain\Identity\PatientOtpService;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Pacijentska prijava sa opcionim OTP korakom — UI ekvivalent PatientAuthController-a (koji
 * ostaje za JSON/mobilnog klijenta). Do sada je postojao SAMO taj JSON endpoint, bez ijedne
 * stranice, pa se pacijent faktički nije mogao prijaviti.
 *
 * SIGURNOSNE GRANICE (iste kao u kontroleru, ne smiju se ovdje olabaviti):
 *  - `config/auth.php` ima JEDAN guard nad JEDNOM `users` tabelom, pa ova forma pogadja i
 *    kredencijale osoblja — zato ide kroz ISTI `patient-login` rate limiter (kljuc email+IP,
 *    vidi AppServiceProvider), inace bi bila drugi, neogranicen ulaz koji obesmisljava
 *    Filamentov limit;
 *  - poruka o gresci je UVIJEK ista bez obzira da li email postoji ili je lozinka pogresna —
 *    razlicite poruke bi bile enumeracija naloga;
 *  - OTP se trazi samo kad `users.mfa_required`; PatientOtpService sam ponistava kod nakon 5
 *    promasaja (fail-closed), rate limit je druga linija odbrane, ne jedina.
 */
#[Layout('components.layouts.public')]
class PatientLogin extends Component
{
    public string $email = '';

    public string $password = '';

    public string $code = '';

    /** Postavljen tek kad je lozinka tacna a nalog trazi drugi faktor. */
    public ?string $loginToken = null;

    public ?string $error = null;

    public function login(): void
    {
        $this->error = null;

        $this->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        if ($this->tooManyAttempts()) {
            return;
        }

        if (! Auth::guard('web')->validate(['email' => $this->email, 'password' => $this->password])) {
            $this->error = __('ui.portal_login_failed');

            return;
        }

        /** @var User|null $user */
        $user = User::query()->where('email', $this->email)->first();

        if ($user === null) {
            $this->error = __('ui.portal_login_failed');

            return;
        }

        if (! $user->requiresLoginOtp()) {
            $this->completeLogin($user);

            return;
        }

        app(PatientOtpService::class)->issue($user);
        $this->loginToken = $user->id;
    }

    public function verifyOtp(): void
    {
        $this->error = null;

        $this->validate(['code' => ['required', 'string']]);

        if ($this->loginToken === null || $this->tooManyAttempts()) {
            return;
        }

        /** @var User|null $user */
        $user = User::query()->find($this->loginToken);

        if ($user === null || ! app(PatientOtpService::class)->verify($user, $this->code)) {
            $this->error = __('ui.portal_otp_failed');
            $this->code = '';

            return;
        }

        $this->completeLogin($user);
    }

    public function render(): View
    {
        return view('livewire.patient.login');
    }

    private function completeLogin(User $user): void
    {
        Auth::guard('web')->login($user);
        session()->regenerate();

        // Povratak na stranicu sa koje je pacijent dosao (npr. online zakazivanje). url.intended
        // postavlja samo nas server, a dodatno se prihvata samo putanja na istom hostu.
        $intended = session()->pull('url.intended');

        if (is_string($intended) && str_starts_with($intended, url('/').'/')) {
            $this->redirect($intended, navigate: true);

            return;
        }

        $this->redirectRoute('patient.portal', navigate: true);
    }

    /**
     * Livewire ne prolazi kroz `throttle` route middleware pri svakom pozivu metode (samo pri
     * prvom GET-u stranice), pa se limiter poziva RUCNO — inace bi forma bila neogranicena
     * uprkos tome sto ruta nosi throttle.
     */
    private function tooManyAttempts(): bool
    {
        $key = 'patient-login-ui|'.mb_strtolower(trim($this->email)).'|'.(request()->ip() ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, maxAttempts: 5)) {
            $this->error = __('ui.portal_login_throttled', ['seconds' => RateLimiter::availableIn($key)]);

            return true;
        }

        RateLimiter::hit($key, decaySeconds: 60);

        return false;
    }
}
