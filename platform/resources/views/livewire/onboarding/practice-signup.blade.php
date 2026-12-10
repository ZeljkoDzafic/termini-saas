@php
    $input = 'w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-[15px] focus:border-brand-600 focus:ring-brand-600';
    $label = 'mb-1 block text-sm font-medium text-stone-800';
@endphp
<div class="bg-canvas-100 min-h-[80vh]">
    <div class="mx-auto grid max-w-6xl gap-10 px-4 sm:px-6 lg:px-8 py-14 sm:py-20 lg:grid-cols-[1fr_1.1fr]">
        <div>
            <p class="inline-flex rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold uppercase tracking-wide text-emerald-800">{{ __('ui.b2b_trial_badge') }}</p>
            <h1 class="mt-5 text-4xl sm:text-5xl font-bold tracking-[-0.04em] text-brand-950 text-balance">{{ __('signup.practice_title') }}</h1>
            <p class="mt-5 text-lg leading-relaxed text-stone-500">{{ __('signup.practice_intro') }}</p>
            <ul class="mt-8 space-y-3 text-[15px] text-stone-700">
                @foreach ([1, 2, 3, 4] as $n)
                    <li class="flex gap-3"><span class="text-brand-600" aria-hidden="true">✓</span>{{ __('signup.practice_point_'.$n) }}</li>
                @endforeach
            </ul>
            <p class="mt-8 text-sm text-stone-500">{{ __('signup.have_account') }} <a href="{{ url('/practice/login') }}" class="font-semibold text-brand-700 underline">{{ __('ui.nav_practice_login') }}</a></p>
        </div>

        <div class="rounded-3xl bg-white p-6 sm:p-8 shadow-sm ring-1 ring-black/[.04]">
            @if ($sent)
                <div class="py-10 text-center" role="status">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
                        <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16v12H4zM4 7l8 6 8-6"/></svg>
                    </div>
                    <h2 class="mt-5 text-2xl font-bold tracking-tight text-brand-950">{{ __('signup.sent_title') }}</h2>
                    <p class="mx-auto mt-3 max-w-sm text-stone-600">{{ __('signup.sent_body', ['email' => $email]) }}</p>
                </div>
            @else
                <form wire:submit="submit" class="space-y-4" novalidate>
                    <div>
                        <label for="s-practice" class="{{ $label }}">{{ __('signup.practice_name') }}</label>
                        <input id="s-practice" type="text" wire:model="practice_name" autocomplete="organization" class="{{ $input }}">
                        @error('practice_name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-[1fr_auto]">
                        <div>
                            <label for="s-city" class="{{ $label }}">{{ __('signup.city') }}</label>
                            <input id="s-city" type="text" wire:model="city" autocomplete="address-level2" class="{{ $input }}">
                            @error('city') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="s-country" class="{{ $label }}">{{ __('signup.country') }}</label>
                            <select id="s-country" wire:model="country_code" class="{{ $input }}">
                                @foreach ($countries as $code)
                                    <option value="{{ $code }}">{{ __('signup.countries.'.$code) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="s-owner" class="{{ $label }}">{{ __('signup.owner_name') }}</label>
                            <input id="s-owner" type="text" wire:model="owner_name" autocomplete="name" class="{{ $input }}">
                            @error('owner_name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="s-phone" class="{{ $label }}">{{ __('signup.phone') }}</label>
                            <input id="s-phone" type="tel" wire:model="phone" autocomplete="tel" inputmode="tel" class="{{ $input }}">
                        </div>
                    </div>
                    <div>
                        <label for="s-email" class="{{ $label }}">{{ __('signup.email') }}</label>
                        <input id="s-email" type="email" wire:model="email" autocomplete="email" class="{{ $input }}">
                        @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="s-password" class="{{ $label }}">{{ __('signup.password') }}</label>
                        <input id="s-password" type="password" wire:model="password" autocomplete="new-password" class="{{ $input }}">
                        <p class="mt-1 text-xs text-stone-500">{{ __('signup.password_hint') }}</p>
                        @error('password') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    </div>
                    <fieldset class="space-y-2">
                        <legend class="mb-1 block text-sm font-medium text-stone-800">{{ __('presets.ui.pick_heading') }}</legend>
                        <p class="text-xs text-stone-500">{{ __('presets.ui.pick_hint') }}</p>
                        <div class="grid gap-2 sm:grid-cols-2" role="radiogroup">
                            @foreach ($presetCards as $card)
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-300 px-3.5 py-3 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
                                    <input type="radio" wire:model.live="preset" value="{{ $card['key'] }}" class="mt-1 text-brand-600 focus:ring-brand-600">
                                    <span><span class="block font-semibold text-brand-950">{{ $card['name'] }}</span><span class="mt-0.5 block text-xs text-stone-500">{{ \Illuminate\Support\Str::limit($card['description'], 110) }}</span></span>
                                </label>
                            @endforeach
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-dashed border-stone-300 px-3.5 py-3 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
                                <input type="radio" wire:model.live="preset" value="" class="mt-1 text-brand-600 focus:ring-brand-600">
                                <span class="font-medium text-stone-700">{{ __('presets.ui.signup_none') }}</span>
                            </label>
                        </div>
                        @if ($preset !== '')
                            <p class="text-xs text-stone-500">{{ __('presets.ui.signup_note') }}</p>
                        @endif
                        @error('preset') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    </fieldset>
                    <div class="hidden" aria-hidden="true"><input type="text" wire:model="website" tabindex="-1" autocomplete="off"></div>
                    <label class="flex items-start gap-3 rounded-xl bg-stone-50 px-4 py-3 text-sm text-stone-700">
                        <input type="checkbox" wire:model="is_dentist" class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
                        <span><span class="font-semibold text-brand-950">{{ __('signup.is_dentist') }}</span><span class="block text-stone-500">{{ __('signup.is_dentist_hint') }}</span></span>
                    </label>
                    <label class="flex items-start gap-3 text-sm text-stone-600">
                        <input type="checkbox" wire:model="terms" class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
                        <span>{!! __('signup.terms', ['terms' => '<a href="'.route('legal.uslovi').'" target="_blank" class="font-medium text-brand-700 underline">'.e(__('ui.legal_terms')).'</a>', 'privacy' => '<a href="'.route('legal.privatnost').'" target="_blank" class="font-medium text-brand-700 underline">'.e(__('ui.legal_privacy')).'</a>']) !!}</span>
                    </label>
                    @error('terms') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    <button type="submit" wire:loading.attr="disabled" class="w-full rounded-2xl bg-brand-950 px-6 py-4 text-base font-semibold text-white transition hover:bg-brand-800 active:scale-[.99] disabled:opacity-60">
                        <span wire:loading.remove wire:target="submit">{{ __('signup.practice_submit') }}</span>
                        <span wire:loading wire:target="submit">…</span>
                    </button>
                </form>
            @endif
        </div>
    </div>
</div>
