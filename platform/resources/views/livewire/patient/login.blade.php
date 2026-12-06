@php
    // Isti jezik forme kao registracija pacijenta/ordinacije: kartica na #f5f5f7, polja 44px+.
    $input = 'w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-[15px] text-brand-950 transition';
    $label = 'mb-1.5 block text-sm font-medium text-stone-800';
@endphp
<div class="bg-[#f5f5f7] min-h-[70vh]">
<div class="mx-auto max-w-md px-4 sm:px-6 py-14 sm:py-20">
    <h1 class="text-3xl sm:text-4xl font-bold tracking-[-0.03em] text-brand-950">{{ __('ui.portal_login_title') }}</h1>
    <p class="mt-3 text-stone-500">{{ __('ui.portal_login_subtitle') }}</p>

    <div class="mt-8 rounded-3xl bg-white p-6 sm:p-8 shadow-sm ring-1 ring-black/[.04]">
    @if ($error)
        <div class="mb-6 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900 ring-1 ring-inset ring-red-200" role="alert">
            {{ $error }}
        </div>
    @endif

    @if ($loginToken === null)
        {{-- Korak 1: email + lozinka --}}
        <form wire:submit="login" class="space-y-4">
            <div>
                <label for="email" class="{{ $label }}">{{ __('ui.portal_email') }}</label>
                <input id="email" type="email" wire:model="email" autocomplete="email" required
                       class="{{ $input }}">
                @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="{{ $label }}">{{ __('ui.portal_password') }}</label>
                <input id="password" type="password" wire:model="password" autocomplete="current-password" required
                       class="{{ $input }}">
                @error('password') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <button type="submit"
                    class="w-full rounded-2xl bg-brand-950 px-6 py-3.5 text-base font-semibold text-white transition hover:bg-brand-800 active:scale-[.98]">
                {{ __('ui.portal_login_submit') }}
            </button>
        </form>
    @else
        {{-- Korak 2: jednokratni kod (samo za naloge sa mfa_required) --}}
        <form wire:submit="verifyOtp" class="space-y-4">
            <p class="text-sm text-stone-700">{{ __('ui.portal_otp_sent') }}</p>

            <div>
                <label for="code" class="{{ $label }}">{{ __('ui.portal_otp_code') }}</label>
                <input id="code" type="text" inputmode="numeric" autocomplete="one-time-code" wire:model="code" required
                       class="{{ $input }} text-center text-lg tracking-[0.4em] tabular-nums">
                @error('code') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <button type="submit"
                    class="w-full rounded-2xl bg-brand-950 px-6 py-3.5 text-base font-semibold text-white transition hover:bg-brand-800 active:scale-[.98]">
                {{ __('ui.portal_otp_submit') }}
            </button>
        </form>
    @endif
    </div>

    <p class="mt-6 text-center text-sm text-stone-500">{{ __('ui.signup_patient_question') }} <a href="{{ route('signup.patient') }}" class="font-semibold text-brand-700 underline underline-offset-2">{{ __('ui.signup_patient_link') }}</a></p>

    {{-- Ustav §1 / pravilo 8: hitni kontakt je dostupan i sa ekrana za prijavu, bez prijave. --}}
    <p class="mt-8 text-center text-sm">
        <a href="{{ route('public.emergency') }}" class="font-medium text-red-700 underline underline-offset-2">{{ __('ui.portal_emergency_link') }}</a>
    </p>
</div>
</div>
