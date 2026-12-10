@php
    $expires = $deadline ?? now()->addHour();
    $params = ['organization' => $organization->id, 'entry' => $entryId];
    $acceptUrl = URL::temporarySignedRoute('waitlist.offer.accept', $expires, $params);
    $declineUrl = URL::temporarySignedRoute('waitlist.offer.decline', $expires, $params);
@endphp

<x-layouts.public :title="__('growth.waitlist.title')">
    <section class="bg-canvas-100 min-h-[70vh] flex items-start justify-center px-4 py-16 sm:py-24">
        <div class="w-full max-w-md">
            <div class="rounded-[1.75rem] bg-white p-8 shadow-[0_0_0_1px_rgba(0,0,0,.05),0_24px_60px_-24px_rgba(29,29,74,.25)]">
                <p class="text-sm font-semibold text-accent-600">{{ __('growth.waitlist.title') }}</p>
                @if ($start)
                    <h1 class="mt-3 text-3xl font-extrabold tracking-tight text-brand-950 tabular-nums">{{ $start->format('d.m.Y.') }}</h1>
                    <p class="text-5xl font-bold tracking-tight text-brand-950 tabular-nums">{{ $start->format('H:i') }}</p>
                @endif
                <div class="mt-5 border-t border-stone-100 pt-5 text-stone-600">
                    <p class="font-semibold text-brand-950">{{ $organization->public_name ?? $organization->legal_name }}</p>
                    @if ($location)
                        <p class="text-sm">{{ trim(($location->street ?? '').', '.($location->city ?? ''), ', ') }}</p>
                    @endif
                </div>

                @if ($state === 'accepted')
                    <div class="mt-6 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ __('growth.waitlist.accepted') }}</div>
                @elseif ($state === 'declined')
                    <div class="mt-6 rounded-2xl bg-stone-100 px-4 py-3 text-sm font-semibold text-stone-700">{{ __('growth.waitlist.declined') }}</div>
                @elseif ($state === 'unavailable' || ! $active)
                    <div class="mt-6 rounded-2xl bg-stone-100 px-4 py-3 text-sm font-semibold text-stone-700">{{ __('growth.waitlist.unavailable') }}</div>
                @else
                    @if ($deadline)
                        <p class="mt-6 text-sm text-stone-500">{{ __('growth.waitlist.deadline', ['time' => $deadline->format('H:i')]) }}</p>
                    @endif
                    <div class="mt-4 flex flex-col gap-3">
                        <form method="post" action="{{ $acceptUrl }}">
                            @csrf
                            <button type="submit" class="w-full rounded-2xl bg-brand-950 px-5 py-4 text-base font-semibold text-white transition hover:bg-brand-800 active:scale-[.98]">{{ __('growth.waitlist.accept') }}</button>
                        </form>
                        <form method="post" action="{{ $declineUrl }}">
                            @csrf
                            <button type="submit" class="w-full rounded-2xl bg-white px-5 py-4 text-base font-semibold text-stone-600 ring-1 ring-stone-200 transition hover:bg-stone-50 active:scale-[.98]">{{ __('growth.waitlist.decline') }}</button>
                        </form>
                    </div>
                @endif
            </div>
        </div>
    </section>
</x-layouts.public>
