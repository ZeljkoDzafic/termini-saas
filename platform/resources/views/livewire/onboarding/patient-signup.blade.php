@php
    $input = 'w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 text-[15px] focus:border-brand-600 focus:ring-brand-600';
    $label = 'mb-1 block text-sm font-medium text-stone-800';
@endphp
<div class="bg-canvas-100 min-h-[70vh]">
    <div class="mx-auto max-w-md px-4 py-14 sm:py-20">
        <h1 class="text-3xl sm:text-4xl font-extrabold tracking-[-0.03em] text-brand-950">{{ __('signup.patient_title') }}</h1>
        <p class="mt-3 text-stone-500">{{ __('signup.patient_intro') }}</p>
        <div class="mt-8 rounded-[1.75rem] bg-white p-6 sm:p-8 shadow-sm ring-1 ring-black/[.04]">
            @if ($sent)
                <div class="py-6 text-center" role="status">
                    <h2 class="text-xl font-extrabold tracking-tight text-brand-950">{{ __('signup.sent_title') }}</h2>
                    <p class="mt-3 text-stone-600">{{ __('signup.sent_body', ['email' => $email]) }}</p>
                </div>
            @else
                <form wire:submit="submit" class="space-y-4" novalidate>
                    <div>
                        <label for="p-name" class="{{ $label }}">{{ __('signup.full_name') }}</label>
                        <input id="p-name" type="text" wire:model="name" autocomplete="name" class="{{ $input }}">
                        @error('name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="p-email" class="{{ $label }}">{{ __('signup.email') }}</label>
                        <input id="p-email" type="email" wire:model="email" autocomplete="email" class="{{ $input }}">
                        @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="p-phone" class="{{ $label }}">{{ __('signup.phone') }}</label>
                        <input id="p-phone" type="tel" wire:model="phone" autocomplete="tel" inputmode="tel" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="p-password" class="{{ $label }}">{{ __('signup.password') }}</label>
                        <input id="p-password" type="password" wire:model="password" autocomplete="new-password" class="{{ $input }}">
                        <p class="mt-1 text-xs text-stone-500">{{ __('signup.password_hint') }}</p>
                        @error('password') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    </div>
                    <div class="hidden" aria-hidden="true"><input type="text" wire:model="website" tabindex="-1" autocomplete="off"></div>
                    <label class="flex items-start gap-3 text-sm text-stone-600">
                        <input type="checkbox" wire:model="terms" class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
                        <span>{!! __('signup.terms', ['terms' => '<a href="'.route('legal.uslovi').'" target="_blank" class="font-medium text-brand-700 underline">'.e(__('ui.legal_terms')).'</a>', 'privacy' => '<a href="'.route('legal.privatnost').'" target="_blank" class="font-medium text-brand-700 underline">'.e(__('ui.legal_privacy')).'</a>']) !!}</span>
                    </label>
                    @error('terms') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    <button type="submit" wire:loading.attr="disabled" class="w-full rounded-2xl bg-brand-950 px-6 py-3.5 text-base font-semibold text-white transition hover:bg-brand-800 disabled:opacity-60">{{ __('signup.patient_submit') }}</button>
                </form>
            @endif
        </div>
        <p class="mt-6 text-center text-sm text-stone-500">{{ __('signup.have_account') }} <a href="{{ route('patient.login-page') }}" class="font-semibold text-brand-700 underline">{{ __('ui.nav_patient_login') }}</a></p>
    </div>
</div>
