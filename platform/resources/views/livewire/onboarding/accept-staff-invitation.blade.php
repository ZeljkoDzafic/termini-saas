@php $input = 'w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 text-[15px] focus:border-brand-600 focus:ring-brand-600'; @endphp
<div class="bg-canvas-100 min-h-[70vh]">
    <div class="mx-auto max-w-md px-4 py-14 sm:py-20">
        <div class="rounded-[1.75rem] bg-white p-6 sm:p-8 shadow-sm ring-1 ring-black/[.04]">
            @if (! $invitation)
                <h1 class="text-2xl font-extrabold tracking-tight text-brand-950">{{ __('signup.invite_invalid_title') }}</h1>
                <p class="mt-3 text-stone-600">{{ __('signup.invite_invalid_body') }}</p>
            @else
                <p class="text-sm font-semibold text-accent-600">{{ __('signup.invite_title') }}</p>
                <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-brand-950">{{ __('signup.invite_heading', ['practice' => $practice]) }}</h1>
                <p class="mt-3 text-stone-600">{{ __('signup.invite_body', ['role' => __('signup.roles.'.$invitation->role), 'email' => $invitation->email]) }}</p>

                @if ($error)
                    <p class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900 ring-1 ring-red-200" role="alert">{{ $error }}</p>
                @endif

                @if ($existingAccount && $signedInAs === null)
                    <a href="{{ url('/practice/login') }}" class="mt-6 block w-full rounded-2xl bg-brand-950 px-6 py-3.5 text-center text-base font-semibold text-white">{{ __('signup.invite_login_first') }}</a>
                    <p class="mt-3 text-center text-xs text-stone-500">{{ __('signup.invite_login_hint') }}</p>
                @else
                    <form wire:submit="accept" class="mt-6 space-y-4">
                        @if ($invitation->role === 'dentist' && $invitation->display_name === null)
                            <div>
                                <label for="i-name" class="mb-1 block text-sm font-medium text-stone-800">{{ __('signup.dentist_display_name') }}</label>
                                <input id="i-name" type="text" wire:model="display_name" placeholder="dr" class="{{ $input }}">
                                @error('display_name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                            </div>
                        @endif
                        @if (! $existingAccount)
                            <div>
                                <label for="i-password" class="mb-1 block text-sm font-medium text-stone-800">{{ __('signup.password') }}</label>
                                <input id="i-password" type="password" wire:model="password" autocomplete="new-password" class="{{ $input }}">
                                <p class="mt-1 text-xs text-stone-500">{{ __('signup.password_hint') }}</p>
                                @error('password') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                            </div>
                        @endif
                        <button type="submit" class="w-full rounded-2xl bg-brand-950 px-6 py-3.5 text-base font-semibold text-white hover:bg-brand-800">{{ __('signup.invite_accept') }}</button>
                    </form>
                @endif
            @endif
        </div>
    </div>
</div>
