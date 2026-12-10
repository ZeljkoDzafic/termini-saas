<?php

declare(strict_types=1);

namespace App\Livewire\Onboarding;

use App\Domain\Onboarding\SignupService;
use App\Domain\Presets\PresetRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Registracija biznisa (Start, 30 dana besplatno). Forma samo salje email za potvrdu;
 * biznis nastaje tek po potvrdi (SignupService). Odgovor je isti i kad email vec postoji.
 */
#[Layout('components.layouts.public')]
class PracticeSignup extends Component
{
    public string $practice_name = '';

    public string $city = '';

    public string $country_code = 'BA';

    public string $owner_name = '';

    public string $phone = '';

    public string $email = '';

    public string $password = '';

    public bool $is_dentist = true;

    /** Izabrani preset djelatnosti (kljuc) ili prazno za bez preseta. */
    public string $preset = '';

    public bool $terms = false;

    /** Honeypot: ljudi ga ne vide, botovi ga popune. */
    public string $website = '';

    public bool $sent = false;

    public function submit(SignupService $signups, PresetRegistry $presets): void
    {
        $this->validate([
            'preset' => ['nullable', 'string', Rule::in(['', ...$presets->enabledBuiltinKeys()])],
            'practice_name' => ['required', 'string', 'min:2', 'max:120'],
            'city' => ['required', 'string', 'min:2', 'max:80'],
            'country_code' => ['required', Rule::in(array_keys(SignupService::COUNTRIES))],
            'owner_name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'password' => ['required', 'string', 'min:10', 'max:200'],
            'is_dentist' => ['boolean'],
            'terms' => ['accepted'],
        ]);

        if ($this->website !== '' || ! RateLimiter::attempt('signup:'.request()->ip(), 5, fn () => true, 3600)) {
            $this->sent = true;

            return;
        }

        $signups->requestPractice([
            'practice_name' => $this->practice_name,
            'city' => $this->city,
            'country_code' => $this->country_code,
            'owner_name' => $this->owner_name,
            'phone' => $this->phone !== '' ? $this->phone : null,
            'email' => $this->email,
            'password' => $this->password,
            'is_dentist' => $this->is_dentist,
            'preset_key' => $this->preset !== '' ? $this->preset : null,
        ], app()->getLocale());

        $this->reset('password');
        $this->sent = true;
    }

    public function render(PresetRegistry $presets): View
    {
        $view = view('livewire.onboarding.practice-signup', [
            'countries' => array_keys(SignupService::COUNTRIES),
            'presetCards' => $presets->catalog(app()->getLocale(), false),
        ]);
        $titled = $view->title(__('signup.practice_title'));

        return $titled instanceof View ? $titled : $view;
    }
}
