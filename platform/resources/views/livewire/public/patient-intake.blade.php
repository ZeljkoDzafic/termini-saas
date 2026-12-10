<div class="bg-canvas-100 min-h-[70vh]">
    <div class="mx-auto max-w-2xl px-4 sm:px-6 py-10">
        <p class="text-sm font-semibold text-brand-700">{{ $location->name }}</p>
        <h1 class="mt-1 text-3xl font-bold tracking-[-0.03em] text-brand-950">{{ __('ui.intake_title') }}</h1>
        <p class="mt-2 text-stone-600">{{ __('ui.intake_intro') }}</p>

        @if ($done)
            <div class="mt-8 rounded-3xl bg-white p-8 text-center shadow-sm ring-1 ring-black/[.04]" role="status">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
                    <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>
                </div>
                <h2 class="mt-5 text-2xl font-bold text-brand-950">{{ __('ui.intake_done_title') }}</h2>
                <p class="mt-2 text-stone-600">{{ __('ui.intake_done_body') }}</p>
                <button type="button" wire:click="again" class="mt-6 rounded-xl bg-white px-5 py-3 text-sm font-semibold text-brand-950 ring-1 ring-black/10">{{ __('ui.intake_again') }}</button>
            </div>
        @else
            <form wire:submit="submit" class="mt-8 space-y-4">
                <section class="space-y-4 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-black/[.04]">
                    <h2 class="text-lg font-semibold text-brand-950">{{ __('ui.intake_about_you') }}</h2>
                    <div>
                        <label for="i-name" class="mb-1 block text-sm font-medium text-stone-800">{{ __('ui.book_name') }}</label>
                        <input id="i-name" type="text" wire:model="name" autocomplete="name" required class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                        @error('name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="i-dob" class="mb-1 block text-sm font-medium text-stone-800">{{ __('ui.intake_dob') }}</label>
                            <input id="i-dob" type="date" wire:model="dateOfBirth" autocomplete="bday" class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                            @error('dateOfBirth') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="i-contact" class="mb-1 block text-sm font-medium text-stone-800">{{ __('ui.intake_contact') }}</label>
                            <input id="i-contact" type="text" wire:model="contact" autocomplete="tel" required class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                            @error('contact') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </section>

                @php($infoFields = array_values(array_filter($definition['fields'], fn ($f) => ! $f['health'] && $f['type'] !== 'consent')))
                @php($healthFields = array_values(array_filter($definition['fields'], fn ($f) => $f['health'])))
                @php($consentFields = array_values(array_filter($definition['fields'], fn ($f) => $f['type'] === 'consent')))

                @if ($infoFields !== [])
                    <section class="space-y-4 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-black/[.04]">
                        <h2 class="text-lg font-semibold text-brand-950">{{ $definition['title'] }}</h2>
                        @foreach ($infoFields as $field)
                            @include('livewire.public.partials.intake-field', ['field' => $field])
                        @endforeach
                    </section>
                @endif

                @if ($healthFields !== [])
                    <section class="space-y-4 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-black/[.04]">
                        <h2 class="text-lg font-semibold text-brand-950">{{ __('ui.intake_health') }}</h2>
                        <p class="text-sm text-stone-500">{{ __('intake_forms.health_optional') }}</p>
                        @foreach ($consentFields as $field)
                            @if (($field['scope'] ?? null) === 'health')
                                <label class="flex items-start gap-3 text-sm text-stone-700">
                                    <input type="checkbox" wire:model.live="consents.{{ $field['code'] }}" class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
                                    <span>{{ $field['label'] }}</span>
                                </label>
                            @endif
                        @endforeach
                        @if ($consents[collect($consentFields)->firstWhere('scope', 'health')['code'] ?? ''] ?? false)
                            @foreach ($healthFields as $field)
                                @include('livewire.public.partials.intake-field', ['field' => $field])
                            @endforeach
                        @endif
                    </section>
                @endif

                @foreach ($consentFields as $field)
                    @if (($field['scope'] ?? null) !== 'health')
                        <label class="flex items-start gap-3 px-1 text-sm text-stone-600">
                            <input type="checkbox" wire:model="consents.{{ $field['code'] }}" class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
                            <span>{{ $field['label'] }}</span>
                        </label>
                    @endif
                @endforeach

                <div class="hidden" aria-hidden="true"><input type="text" wire:model="website" tabindex="-1" autocomplete="off"></div>
                <label class="flex items-start gap-3 px-1 text-sm text-stone-600">
                    <input type="checkbox" wire:model="privacy" class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
                    <span>{{ __('ui.intake_privacy') }} <a href="{{ route('legal.privatnost') }}" class="font-medium text-brand-700 underline" target="_blank">{{ __('ui.book_privacy_link') }}</a></span>
                </label>
                @error('privacy') <p class="px-1 text-sm text-red-700">{{ $message }}</p> @enderror
                @if ($error)<p class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900 ring-1 ring-red-200" role="alert">{{ $error }}</p>@endif

                <button type="submit" wire:loading.attr="disabled" class="w-full rounded-2xl bg-brand-950 px-6 py-4 text-base font-semibold text-white transition hover:bg-brand-800 disabled:opacity-60">{{ __('ui.intake_submit') }}</button>
            </form>
        @endif
    </div>
</div>
