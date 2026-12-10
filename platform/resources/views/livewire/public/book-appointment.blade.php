<div class="bg-canvas-100 min-h-[70vh]">
    <div class="mx-auto max-w-3xl px-4 sm:px-6 py-10 sm:py-14">

        <a href="{{ route('public.practice-profile', ['slug' => $location->public_slug]) }}" class="inline-flex items-center gap-1 text-sm font-medium text-stone-500 hover:text-brand-700">← {{ $location->name }}</a>
        <h1 class="mt-3 text-3xl sm:text-4xl font-bold tracking-[-0.03em] text-brand-950">{{ __('ui.book_title') }}</h1>

        {{-- Kontakt biznisa vidljiv prije forme (pravilo 8) --}}
        @if ($contactPhone)
            <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-brand-50 px-5 py-4 ring-1 ring-brand-100">
                <p class="text-sm font-medium text-brand-950">{{ __('ui.book_contact') }}</p>
                <a href="tel:{{ $contactPhone }}" class="rounded-xl bg-white px-4 py-2 text-sm font-semibold text-brand-900 ring-1 ring-brand-200">{{ $contactPhone }}</a>
            </div>
        @endif

        @if ($done !== null && isset($done['deposit']))
            {{-- Depozit: termin se drzi do uplate; kartica se unosi na hostovanoj formi provajdera --}}
            <div class="mt-8 rounded-3xl bg-white p-8 sm:p-10 text-center shadow-sm ring-1 ring-black/[.04]" role="status">
                <h2 class="text-2xl font-bold tracking-tight text-brand-950">{{ __('ui.book_deposit_title') }}</h2>
                <p class="mx-auto mt-3 max-w-md text-stone-600">{{ __('ui.book_deposit_body', ['time' => $done['time'], 'until' => $done['deposit']['until'], 'amount' => $done['deposit']['amount']]) }}</p>
                <p class="mx-auto mt-2 max-w-md text-sm text-stone-500">{{ __('ui.book_deposit_policy', ['hours' => $done['deposit']['hours']]) }}</p>
                <form method="{{ $done['deposit']['method'] }}" action="{{ $done['deposit']['url'] }}" class="mt-8">
                    @foreach ($done['deposit']['fields'] as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <button type="submit" class="rounded-xl bg-brand-600 px-6 py-3 text-sm font-semibold text-white transition hover:bg-brand-700">{{ __('ui.book_deposit_pay') }}</button>
                </form>
            </div>
        @elseif ($done !== null)
            <div class="mt-8 rounded-3xl bg-white p-8 sm:p-10 text-center shadow-sm ring-1 ring-black/[.04]" role="status">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full {{ $done['status'] === 'confirmed' ? 'bg-emerald-100 text-emerald-600' : 'bg-amber-100 text-amber-600' }}">
                    <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>
                </div>
                <h2 class="mt-5 text-2xl font-bold tracking-tight text-brand-950">{{ __($done['status'] === 'confirmed' ? 'ui.book_done_confirmed_title' : 'ui.book_done_requested_title') }}</h2>
                <p class="mx-auto mt-3 max-w-md text-stone-600">{{ __($done['status'] === 'confirmed' ? 'ui.book_done_confirmed_body' : 'ui.book_done_requested_body', ['time' => $done['time'], 'practice' => $location->name]) }}</p>
                <div class="mt-8 flex flex-wrap justify-center gap-3">
                    @if ($patient)
                        <a href="{{ route('patient.portal') }}" class="rounded-xl bg-brand-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-brand-700">{{ __('ui.book_portal_link') }}</a>
                    @endif
                    <a href="{{ route('public.practice-profile', ['slug' => $location->public_slug]) }}" class="rounded-xl bg-white px-5 py-3 text-sm font-semibold text-brand-950 ring-1 ring-black/10">{{ $location->name }}</a>
                </div>
            </div>
        @elseif ($services === [])
            <div class="mt-8 rounded-3xl bg-white p-8 text-center text-stone-600 ring-1 ring-black/[.04]">{{ __('ui.book_no_services') }}</div>
        @else
            <div class="mt-8 space-y-4">

                {{-- 1. Usluga --}}
                <section class="rounded-3xl bg-white p-6 sm:p-7 shadow-sm ring-1 ring-black/[.04]">
                    <h2 class="flex items-center gap-3 text-lg font-semibold text-brand-950"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-950 text-xs font-bold text-white">1</span>{{ __('ui.book_step_service') }}</h2>
                    <div class="mt-5 grid gap-2 sm:grid-cols-2">
                        @foreach ($services as $id => $item)
                            <button type="button" wire:click="chooseService('{{ $id }}')" wire:key="svc-{{ $id }}"
                                    @class(['rounded-2xl px-4 py-3.5 text-left transition ring-1',
                                        'bg-brand-950 text-white ring-brand-950' => $serviceId === $id,
                                        'bg-white text-brand-950 ring-black/10 hover:ring-brand-400' => $serviceId !== $id])
                                    aria-pressed="{{ $serviceId === $id ? 'true' : 'false' }}">
                                <span class="block font-semibold">{{ $item['name'] }}</span>
                                <span @class(['mt-0.5 block text-xs', 'text-white/70' => $serviceId === $id, 'text-stone-500' => $serviceId !== $id])>{{ __('ui.book_minutes', ['minutes' => $item['duration']]) }}</span>
                                @if ($item['deposit'])
                                    <span @class(['mt-0.5 block text-xs', 'text-white/70' => $serviceId === $id, 'text-stone-500' => $serviceId !== $id])>{{ __('ui.book_deposit_note', ['amount' => $item['deposit']]) }}</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </section>

                {{-- 2. Dan i vrijeme --}}
                @if ($service)
                    <section class="rounded-3xl bg-white p-6 sm:p-7 shadow-sm ring-1 ring-black/[.04]">
                        <h2 class="flex items-center gap-3 text-lg font-semibold text-brand-950"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-950 text-xs font-bold text-white">2</span>{{ __('ui.book_step_time') }}</h2>

                        <div class="-mx-1 mt-5 flex gap-2 overflow-x-auto px-1 pb-2" role="listbox" aria-label="{{ __('ui.book_step_time') }}">
                            @foreach ($days as $day)
                                @php($key = $day->toDateString())
                                <button type="button" wire:click="chooseDate('{{ $key }}')" wire:key="day-{{ $key }}"
                                        @class(['flex w-16 shrink-0 flex-col items-center rounded-2xl py-2.5 transition ring-1',
                                            'bg-brand-950 text-white ring-brand-950' => $date === $key,
                                            'bg-white text-brand-950 ring-black/10 hover:ring-brand-400' => $date !== $key])>
                                    <span @class(['text-[11px] font-semibold uppercase', 'text-white/70' => $date === $key, 'text-stone-400' => $date !== $key])>{{ $day->translatedFormat('D') }}</span>
                                    <span class="text-lg font-bold tabular-nums">{{ $day->format('d') }}</span>
                                    <span @class(['text-[11px]', 'text-white/70' => $date === $key, 'text-stone-400' => $date !== $key])>{{ $day->translatedFormat('M') }}</span>
                                </button>
                            @endforeach
                        </div>

                        <div class="mt-4" wire:loading.class="opacity-50">
                            @if ($times === [])
                                <p class="rounded-2xl bg-stone-50 px-4 py-6 text-center text-sm text-stone-500">{{ __('ui.book_no_slots') }}</p>
                            @else
                                <div class="grid grid-cols-4 gap-2 sm:grid-cols-6">
                                    @foreach ($times as $time)
                                        <button type="button" wire:click="chooseSlot('{{ $time['key'] }}')" wire:key="t-{{ $time['key'] }}"
                                                @class(['rounded-xl py-2.5 text-sm font-semibold tabular-nums transition ring-1',
                                                    'bg-brand-600 text-white ring-brand-600' => $slot === $time['key'],
                                                    'bg-white text-brand-900 ring-black/10 hover:ring-brand-400' => $slot !== $time['key']])>
                                            {{ $time['label'] }}
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </section>
                @endif

                {{-- 3. Podaci i potvrda --}}
                @if ($service && $selected)
                    <section class="rounded-3xl bg-white p-6 sm:p-7 shadow-sm ring-1 ring-black/[.04]">
                        <h2 class="flex items-center gap-3 text-lg font-semibold text-brand-950"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-950 text-xs font-bold text-white">3</span>{{ __('ui.book_step_details') }}</h2>

                        <div class="mt-5 rounded-2xl bg-canvas-100 px-5 py-4">
                            <p class="text-sm text-stone-500">{{ $service->name }}</p>
                            <p class="text-lg font-semibold text-brand-950">{{ $selected->translatedFormat('l, d.m.Y.') }} · {{ $selected->format('H:i') }}</p>
                            <p class="text-sm text-stone-500">{{ $location->name }}</p>
                        </div>

                        <form wire:submit="submit" class="mt-5 space-y-4">
                            @if ($patient)
                                <p class="text-sm text-stone-600">{{ __($services[$serviceId]['request'] ? 'ui.book_patient_request_note' : 'ui.book_patient_direct_note') }}</p>
                            @else
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="book-name" class="mb-1 block text-sm font-medium text-stone-800">{{ __('ui.book_name') }}</label>
                                        <input id="book-name" type="text" wire:model="name" autocomplete="name" required class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                                        @error('name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label for="book-phone" class="mb-1 block text-sm font-medium text-stone-800">{{ __('ui.book_phone') }}</label>
                                        <input id="book-phone" type="tel" wire:model="phone" autocomplete="tel" inputmode="tel" required class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                                        @error('phone') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                                <div class="hidden" aria-hidden="true"><input type="text" wire:model="website" tabindex="-1" autocomplete="off"></div>
                                <label class="flex items-start gap-3 text-sm text-stone-600">
                                    <input type="checkbox" wire:model="privacy" class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
                                    <span>{{ __('ui.book_privacy') }} <a href="{{ route('legal.privatnost') }}" class="font-medium text-brand-700 underline" target="_blank">{{ __('ui.book_privacy_link') }}</a></span>
                                </label>
                                @error('privacy') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                                <p class="text-sm text-stone-500">{{ __('ui.book_guest_note') }} <a href="{{ route('patient.login-page') }}" class="font-medium text-brand-700 underline">{{ __('ui.book_have_account') }}</a></p>
                            @endif

                            @if ($error)
                                <p class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900 ring-1 ring-red-200" role="alert">{{ $error }}</p>
                            @endif

                            <button type="submit" wire:loading.attr="disabled" class="w-full rounded-2xl bg-brand-950 px-6 py-4 text-base font-semibold text-white transition hover:bg-brand-800 active:scale-[.99] disabled:opacity-60">
                                <span wire:loading.remove wire:target="submit">{{ __($patient && ! $services[$serviceId]['request'] ? 'ui.book_submit_confirm' : 'ui.book_submit_request') }}</span>
                                <span wire:loading wire:target="submit">…</span>
                            </button>
                        </form>
                    </section>
                @elseif ($error)
                    <p class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900 ring-1 ring-red-200" role="alert">{{ $error }}</p>
                @endif
            </div>
        @endif
    </div>
</div>
