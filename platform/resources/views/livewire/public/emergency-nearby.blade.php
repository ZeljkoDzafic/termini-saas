<div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-10 sm:py-14">

    {{-- Telefon je UVIJEK prvi, prije bilo kakve pretrage — Ustav §8 --}}
    <div class="rounded-3xl bg-white p-8 text-center shadow-[0_0_0_1px_rgba(0,0,0,.04),0_2px_6px_rgba(0,0,0,.03)] ring-2 ring-inset ring-red-100 sm:p-10">
        <p class="mx-auto max-w-xl text-sm font-semibold text-red-700 uppercase tracking-wide text-balance">{{ $response->emergencyNotice }}</p>
        <a href="tel:{{ $response->emergencyPhonePublic }}" class="mt-5 inline-flex min-h-14 items-center justify-center gap-3 rounded-full bg-red-600 px-8 text-3xl font-bold tabular-nums tracking-tight text-white shadow-[0_14px_30px_-16px_rgba(185,28,28,.8)] transition hover:bg-red-700 active:scale-[.98]">
            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2Z"/></svg>
            {{ $response->emergencyPhonePublic }}
        </a>
        <p class="mt-4 text-sm text-stone-600">{{ __('ui.emergency_call_first_note') }}</p>
    </div>

    <div class="mt-10">
        <h1 class="text-3xl font-bold tracking-[-0.03em] text-brand-950">{{ __('ui.emergency_title') }}</h1>
        <p class="mt-2 text-base text-stone-500">{{ __('ui.emergency_subtitle') }}</p>

        <div class="mt-6 flex flex-wrap items-center gap-3">
            <input type="text" wire:model.live.debounce.400ms="city" placeholder="{{ __('ui.emergency_city_placeholder') }}"
                   aria-label="{{ __('ui.emergency_city_placeholder') }}" class="w-full sm:w-72 rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-[15px] text-brand-950 placeholder:text-stone-400">
            <button type="button" x-data="geolocationButton" @click="useMyLocation"
                    class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-white px-4 text-sm font-semibold text-brand-700 ring-1 ring-black/10 transition hover:bg-stone-50">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3"/></svg>
                {{ __('ui.use_my_location') }}
            </button>
        </div>

        <div class="mt-8">
            @if (! $searched)
                <p class="text-sm text-stone-500">{{ __('ui.emergency_enter_city') }}</p>
            @elseif (empty($response->locations))
                <div class="rounded-3xl border-2 border-dashed border-stone-300 bg-white p-8 text-center">
                    <p class="text-stone-600">{{ __('ui.emergency_none_nearby') }}</p>
                </div>
            @else
                @if ($response->radiusExpandedToKm !== null)
                    <p class="text-xs text-stone-500 mb-4">{{ __('ui.emergency_radius_expanded', ['km' => (int) $response->radiusExpandedToKm]) }}</p>
                @endif
                <div class="space-y-4">
                    @foreach ($response->locations as $location)
                        <div class="flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-white p-5 sm:p-6 shadow-[0_0_0_1px_rgba(0,0,0,.04),0_2px_6px_rgba(0,0,0,.03)]">
                            <div>
                                <h3 class="font-semibold tracking-tight text-brand-950">{{ $location->name }}</h3>
                                <p class="mt-1 text-sm text-stone-500">
                                    @if ($location->distanceKm !== null)
                                        {{ number_format($location->distanceKm, 1) }} km ·
                                    @endif
                                    {{ __('ui.on_duty_until') }} {{ $location->dutyUntil->format('H:i') }}
                                    @if ($location->walkInOnly)
                                        · <span class="text-amber-700 font-medium">{{ __('ui.walk_in_only') }}</span>
                                    @endif
                                </p>
                            </div>
                            @if ($location->phone)
                                <a href="tel:{{ $location->phone }}" class="inline-flex min-h-11 items-center rounded-full bg-red-600 px-5 text-sm font-semibold tabular-nums text-white transition hover:bg-red-700 active:scale-[.98]">
                                    {{ __('ui.call_action') }} {{ $location->phone }}
                                </a>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
