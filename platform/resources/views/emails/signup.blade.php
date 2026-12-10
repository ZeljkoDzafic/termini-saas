{{-- Potvrda registracije: transakciona poruka, bez marketinskog sadrzaja i bez ikakvih podataka iz forme. --}}
@if ($url)
    <p>{{ __($kind === 'practice' ? 'signup.mail_practice_intro' : 'signup.mail_patient_intro') }}</p>
    <p><a href="{{ $url }}" style="display:inline-block;background:#1d1d4a;color:#fff;padding:12px 20px;border-radius:10px;text-decoration:none;font-weight:600">{{ __('signup.mail_confirm') }}</a></p>
    <p style="color:#78716c;font-size:13px">{{ __('signup.mail_expiry', ['hours' => \App\Domain\Onboarding\SignupService::TTL_HOURS]) }}</p>
@else
    <p>{{ __('signup.mail_exists') }}</p>
    <p><a href="{{ $loginUrl }}">{{ __('signup.mail_login') }}</a></p>
@endif
<p style="color:#78716c;font-size:13px">{{ __('signup.mail_not_you') }}</p>
