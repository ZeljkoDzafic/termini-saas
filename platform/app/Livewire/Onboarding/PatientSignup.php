<?php

declare(strict_types=1);

namespace App\Livewire\Onboarding;

use App\Domain\Onboarding\SignupService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Registracija pacijenta: nalog za portal (termini, zubi, saglasnosti, ko je pristupao). Karton
 * u ordinaciji se NE pravi ovdje; ordinacija ga vodi i povezuje uz pacijentovu saglasnost.
 */
#[Layout('components.layouts.public')]
class PatientSignup extends Component
{
    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $password = '';

    public bool $terms = false;

    public string $website = '';

    public bool $sent = false;

    public function submit(SignupService $signups): void
    {
        $this->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'password' => ['required', 'string', 'min:10', 'max:200'],
            'terms' => ['accepted'],
        ]);

        if ($this->website !== '' || ! RateLimiter::attempt('signup:'.request()->ip(), 5, fn () => true, 3600)) {
            $this->sent = true;

            return;
        }

        $signups->requestPatient([
            'name' => $this->name,
            'phone' => $this->phone !== '' ? $this->phone : null,
            'email' => $this->email,
            'password' => $this->password,
        ], app()->getLocale());

        $this->reset('password');
        $this->sent = true;
    }

    public function render(): View
    {
        $view = view('livewire.onboarding.patient-signup');
        $titled = $view->title(__('signup.patient_title'));

        return $titled instanceof View ? $titled : $view;
    }
}
