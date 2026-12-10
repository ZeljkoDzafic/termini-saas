@php
    $tz = $appointment->location->timezone ?? config('app.timezone');
    $current = $appointment->slot->start?->setTimezone((string) $tz);
    $action = URL::temporarySignedRoute('appointment.reschedule.store', $appointment->slot->start ?? now()->addDay(), ['organization' => $organization->id, 'appointment' => $appointment->id]);
    $back = URL::temporarySignedRoute('appointment.respond', $appointment->slot->start ?? now()->addDay(), ['organization' => $organization->id, 'appointment' => $appointment->id]);
@endphp

<x-layouts.public :title="__('growth.reschedule.title')">
    <section class="bg-canvas-100 min-h-[70vh] flex items-start justify-center px-4 py-16 sm:py-24">
        <div class="w-full max-w-md">
            <div class="rounded-[1.75rem] bg-white p-8 shadow-[0_0_0_1px_rgba(0,0,0,.05),0_24px_60px_-24px_rgba(29,29,74,.25)]">
                <p class="text-sm font-semibold text-accent-600">{{ __('growth.reschedule.title') }}</p>
                <p class="mt-2 font-semibold text-brand-950">{{ $organization->public_name ?? $organization->legal_name }}</p>
                @if ($current)
                    <p class="text-sm text-stone-500 tabular-nums">{{ $current->format('d.m.Y. H:i') }}</p>
                @endif
                <p class="mt-4 text-sm text-stone-600">{{ __('growth.reschedule.intro') }}</p>

                @if ($error)
                    <div class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">
                        {{ $error === 'unavailable' ? __('growth.reschedule.error_unavailable') : __('growth.reschedule.error_invalid') }}
                    </div>
                @endif

                @if ($options === [])
                    <p class="mt-6 text-sm text-stone-500">{{ __('growth.reschedule.no_slots') }}</p>
                @else
                    <form method="post" action="{{ $action }}" class="mt-6 space-y-5">
                        @csrf
                        @foreach ($options as $day => $slots)
                            <fieldset>
                                <legend class="text-sm font-semibold text-brand-950 tabular-nums">{{ \Carbon\CarbonImmutable::parse($day)->format('d.m.Y.') }}</legend>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @foreach ($slots as $slot)
                                        <label class="cursor-pointer">
                                            <input type="radio" name="slot" value="{{ $slot['starts_at'] }}" class="peer sr-only" required>
                                            <span class="inline-block rounded-xl px-3 py-2 text-sm font-semibold tabular-nums ring-1 ring-stone-200 peer-checked:bg-brand-600 peer-checked:text-white transition hover:bg-brand-700 peer-focus-visible:ring-2">{{ $slot['label'] }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                        <button type="submit" class="w-full rounded-2xl bg-brand-950 px-5 py-4 text-base font-semibold text-white transition hover:bg-brand-800 active:scale-[.98]">{{ __('growth.reschedule.submit') }}</button>
                    </form>
                @endif

                <a href="{{ $back }}" class="mt-4 block text-center text-sm text-stone-500 underline">{{ __('growth.reschedule.back') }}</a>
            </div>
        </div>
    </section>
</x-layouts.public>
