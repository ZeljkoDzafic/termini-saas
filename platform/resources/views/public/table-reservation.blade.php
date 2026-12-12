<x-layouts.public :title="__('tables.manage.title')">
    <section class="bg-canvas-100 min-h-[70vh] flex items-start justify-center px-4 py-16 sm:py-24">
        <div class="w-full max-w-md">
            <div class="rounded-[1.75rem] bg-white p-8 shadow-[0_0_0_1px_rgba(0,0,0,.05),0_24px_60px_-24px_rgba(29,29,74,.25)]">
                <p class="text-sm font-semibold text-accent-600">{{ __('tables.manage.title') }}</p>
                @if ($start)
                    <h1 class="mt-3 text-3xl font-extrabold tracking-tight text-brand-950 tabular-nums">{{ $start->format('d.m.Y.') }}</h1>
                    <p class="text-5xl font-bold tracking-tight text-brand-950 tabular-nums">{{ $start->format('H:i') }}</p>
                @endif
                <div class="mt-5 border-t border-stone-100 pt-5 text-stone-600">
                    <p class="font-semibold text-brand-950">{{ $organization->public_name ?? $organization->legal_name }}</p>
                    @if (trim(($location->street ?? '').' '.($location->city ?? '')) !== '')
                        <p class="text-sm">{{ trim(($location->street ?? '').', '.($location->city ?? ''), ', ') }}</p>
                    @endif
                    <p class="mt-2 text-sm">{{ __('tables.public.party_option', ['count' => $party]) }}</p>
                </div>

                @if ($state === 'cancelled')
                    <div class="mt-6 rounded-2xl bg-stone-100 px-4 py-3 text-sm font-semibold text-stone-700" role="status">{{ __('tables.manage.cancelled') }}</div>
                @elseif ($state === 'changed')
                    <div class="mt-6 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700" role="status">{{ __('tables.manage.changed') }}</div>
                @elseif ($state === 'unavailable' || $state === 'invalid')
                    <div class="mt-6 rounded-2xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ __('tables.manage.unavailable') }}</div>
                @endif

                @if ($active)
                    @if ($appointment->status->value === 'requested')
                        <p class="mt-6 text-sm text-stone-600">{{ __('tables.manage.requested') }}</p>
                    @endif

                    @if ($canChange)
                        <h2 class="mt-6 text-lg font-semibold text-brand-950">{{ __('tables.manage.change') }}</h2>
                        <form method="get" class="mt-3 grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="tm-date" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.manage.date') }}</label>
                                <input id="tm-date" type="date" name="datum" value="{{ $date ?? $start?->toDateString() }}" min="{{ now($location->timezone)->toDateString() }}" class="w-full rounded-2xl border border-stone-300 px-3 py-2">
                            </div>
                            <div>
                                <label for="tm-party" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.party_label') }}</label>
                                <input id="tm-party" type="number" name="osoba" min="1" max="{{ $maxParty }}" value="{{ request('osoba', $party) }}" class="w-full rounded-2xl border border-stone-300 px-3 py-2">
                            </div>
                            <button type="submit" class="rounded-2xl bg-white px-4 py-2 text-sm font-semibold text-brand-950 ring-1 ring-stone-200 sm:col-span-2">{{ __('tables.manage.show_times') }}</button>
                        </form>
                        @if ($date !== null)
                            @if ($options === [])
                                <p class="mt-3 text-sm text-stone-600">{{ __('tables.public.no_slots') }}</p>
                            @else
                                <form method="post" action="{{ $updateUrl }}" class="mt-3">
                                    @csrf
                                    <input type="hidden" name="party" value="{{ request('osoba', $party) }}">
                                    <div class="grid grid-cols-3 gap-2">
                                        @foreach ($options as $option)
                                            <label class="cursor-pointer rounded-full px-3 py-2 text-center text-sm font-semibold ring-1 ring-stone-200 has-[:checked]:bg-brand-950 has-[:checked]:text-white">
                                                <input type="radio" name="slot" value="{{ $option['key'] }}" class="sr-only" required>{{ $option['label'] }}
                                            </label>
                                        @endforeach
                                    </div>
                                    <button type="submit" class="mt-4 w-full rounded-2xl bg-brand-950 px-5 py-3 text-base font-semibold text-white">{{ __('tables.manage.change_cta') }}</button>
                                </form>
                            @endif
                        @endif
                    @endif

                    @if ($canCancel)
                        @if ($keepsDeposit)
                            <p class="mt-6 text-sm text-amber-800">{{ __('tables.manage.late_cancel_deposit', ['hours' => $location->patient_cancel_notice_hours]) }}</p>
                        @endif
                        <form method="post" action="{{ $cancelUrl }}" class="mt-4" onsubmit="return confirm(@js(__('tables.manage.cancel_confirm')))">
                            @csrf
                            <button type="submit" class="w-full rounded-2xl bg-white px-5 py-4 text-base font-semibold text-red-600 ring-1 ring-stone-200 transition hover:bg-red-50 active:scale-[.98]">{{ __('tables.manage.cancel') }}</button>
                        </form>
                    @else
                        <p class="mt-6 text-sm text-stone-500">{{ __('tables.manage.cancel_blocked') }}</p>
                    @endif
                @elseif ($state === null)
                    <p class="mt-6 text-sm text-stone-500">{{ __('tables.manage.inactive') }}</p>
                @endif

                @if ($bookUrl)
                    <p class="mt-6 text-sm"><a href="{{ $bookUrl }}" class="font-medium text-brand-700 underline">{{ __('tables.manage.book_again') }}</a></p>
                @endif
            </div>
        </div>
    </section>
</x-layouts.public>
