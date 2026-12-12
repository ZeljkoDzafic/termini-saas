<div class="bg-canvas-100 min-h-[70vh]">
    <div class="mx-auto max-w-3xl px-4 sm:px-6 py-10 sm:py-14">

        <a href="{{ route('public.practice-profile', ['slug' => $location->public_slug]) }}" class="inline-flex items-center gap-1 text-sm font-medium text-stone-500 hover:text-brand-700">← {{ $location->name }}</a>
        <h1 class="mt-3 text-4xl sm:text-5xl font-extrabold tracking-[-0.025em] text-brand-950">{{ __('tables.public.title') }}</h1>

        @if ($done !== null && isset($done['deposit']))
            {{-- Depozit: rezervacija se drzi do uplate; kartica se unosi na hostovanoj formi provajdera --}}
            <div class="mt-8 rounded-[2rem] bg-white p-8 sm:p-10 text-center shadow-[0_24px_60px_-30px_rgba(29,29,74,.4)] ring-1 ring-black/[.04]" role="status">
                <h2 class="text-2xl font-bold tracking-tight text-brand-950">{{ __('tables.public.deposit_title') }}</h2>
                <p class="mx-auto mt-3 max-w-md text-stone-600">{{ __('tables.public.deposit_body', ['time' => $done['time'], 'until' => $done['deposit']['until'], 'amount' => $done['deposit']['amount']]) }}</p>
                <p class="mx-auto mt-2 max-w-md text-sm text-stone-500">{{ __('tables.public.deposit_policy', ['hours' => $done['deposit']['hours']]) }}</p>
                <form method="{{ $done['deposit']['method'] }}" action="{{ $done['deposit']['url'] }}" class="mt-8">
                    @foreach ($done['deposit']['fields'] as $fieldName => $value)
                        <input type="hidden" name="{{ $fieldName }}" value="{{ $value }}">
                    @endforeach
                    <button type="submit" class="nt-cta">{{ __('tables.public.deposit_pay') }}</button>
                </form>
            </div>
        @elseif ($done !== null)
            <div class="mt-8 rounded-[2rem] bg-white p-8 sm:p-10 text-center shadow-[0_24px_60px_-30px_rgba(29,29,74,.4)] ring-1 ring-black/[.04]" role="status">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full {{ $done['status'] === 'confirmed' ? 'bg-emerald-100 text-emerald-600' : 'bg-amber-100 text-amber-600' }}">
                    <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>
                </div>
                <h2 class="mt-5 text-2xl font-bold tracking-tight text-brand-950">{{ __($done['status'] === 'confirmed' ? 'tables.public.done_confirmed_title' : 'tables.public.done_requested_title') }}</h2>
                <p class="mx-auto mt-3 max-w-md text-stone-600">{{ __($done['status'] === 'confirmed' ? 'tables.public.done_confirmed_body' : 'tables.public.done_requested_body', ['time' => $done['time'], 'practice' => $location->name, 'count' => $done['party']]) }}</p>
                @if (! empty($done['manage_url']))
                    <p class="mt-6"><a href="{{ $done['manage_url'] }}" class="font-semibold text-brand-700 underline">{{ __('tables.public.done_manage') }}</a></p>
                @endif
                <div class="mt-8 flex flex-wrap justify-center gap-3">
                    <a href="{{ route('public.practice-profile', ['slug' => $location->public_slug]) }}" class="nt-pill !min-h-12 !px-5">{{ $location->name }}</a>
                </div>
            </div>
        @else
            <div class="mt-8 space-y-4">

                {{-- 1. Broj gostiju i dan --}}
                <section class="rounded-[1.75rem] bg-white p-6 sm:p-7 shadow-[0_0_0_1px_rgba(0,0,0,.05),0_10px_30px_-20px_rgba(29,29,74,.3)]">
                    <h2 class="flex items-center gap-3 font-display text-xl font-bold tracking-tight text-brand-950"><span class="flex h-8 w-8 items-center justify-center rounded-full bg-accent-600 text-sm font-bold text-white font-display">1</span>{{ __('tables.public.step_party') }}</h2>
                    <div class="mt-5">
                        <label for="tb-party" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.party_label') }}</label>
                        <select id="tb-party" wire:model.live="party" class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600 sm:w-48">
                            @for ($n = 1; $n <= $maxParty; $n++)
                                <option value="{{ $n }}">{{ __('tables.public.party_option', ['count' => $n]) }}</option>
                            @endfor
                        </select>
                        <p class="mt-2 text-xs text-stone-500">{{ __('tables.public.max_party_note', ['count' => $maxParty]) }}</p>
                        @if ($deposit)
                            <p class="mt-2 text-xs text-stone-600">{{ __('tables.public.deposit_note', ['amount' => $deposit['per_person'], 'count' => $deposit['min_party']]) }}</p>
                        @endif
                    </div>

                    <div class="-mx-1 mt-5 flex gap-2 overflow-x-auto px-1 pb-2" role="listbox" aria-label="{{ __('tables.public.step_time') }}">
                        @foreach ($days as $day)
                            @php($key = $day->toDateString())
                            <button type="button" wire:click="chooseDate('{{ $key }}')" wire:key="day-{{ $key }}"
                                    @class(['flex w-[4.25rem] shrink-0 flex-col items-center rounded-full py-3 transition ring-2 active:scale-95',
                                        'bg-brand-950 text-white ring-brand-950' => $date === $key,
                                        'bg-white text-brand-950 ring-brand-100 hover:ring-brand-400' => $date !== $key])>
                                <span @class(['text-[11px] font-semibold uppercase', 'text-white/85' => $date === $key, 'text-stone-600' => $date !== $key])>{{ $day->translatedFormat('D') }}</span>
                                <span class="font-display text-xl font-bold tabular-nums">{{ $day->format('d') }}</span>
                                <span @class(['text-[11px]', 'text-white/85' => $date === $key, 'text-stone-600' => $date !== $key])>{{ $day->translatedFormat('M') }}</span>
                            </button>
                        @endforeach
                    </div>
                </section>

                {{-- 2. Vrijeme --}}
                <section class="rounded-[1.75rem] bg-white p-6 sm:p-7 shadow-[0_0_0_1px_rgba(0,0,0,.05),0_10px_30px_-20px_rgba(29,29,74,.3)]">
                    <h2 class="flex items-center gap-3 font-display text-xl font-bold tracking-tight text-brand-950"><span class="flex h-8 w-8 items-center justify-center rounded-full bg-accent-600 text-sm font-bold text-white font-display">2</span>{{ __('tables.public.step_time') }}</h2>
                    <div class="mt-4" wire:loading.class="opacity-50">
                        @if ($times === [])
                            <p class="rounded-[1.4rem] bg-stone-50 px-4 py-6 text-center text-sm text-stone-600">{{ __('tables.public.no_slots') }}</p>

                            @if ($waitlistEnabled)
                                @if ($waitlisted)
                                    <p class="mt-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900 ring-1 ring-emerald-200" role="status">{{ __('tables.public.waitlist_done') }}</p>
                                @else
                                    <form wire:submit="joinWaitlist" class="mt-5 space-y-4">
                                        <h3 class="font-display text-base font-bold text-brand-950">{{ __('tables.public.waitlist_title') }}</h3>
                                        <p class="text-sm text-stone-600">{{ __('tables.public.waitlist_body') }}</p>
                                        <div class="grid gap-4 sm:grid-cols-2">
                                            <div>
                                                <label for="tw-from" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.waitlist_from') }}</label>
                                                <input id="tw-from" type="time" wire:model="waitFrom" class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                                            </div>
                                            <div>
                                                <label for="tw-to" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.waitlist_to') }}</label>
                                                <input id="tw-to" type="time" wire:model="waitTo" class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                                            </div>
                                            <div>
                                                <label for="tw-name" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.name') }}</label>
                                                <input id="tw-name" type="text" wire:model="name" autocomplete="name" class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                                                @error('name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                                            </div>
                                            <div>
                                                <label for="tw-phone" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.phone') }}</label>
                                                <input id="tw-phone" type="tel" wire:model="phone" autocomplete="tel" inputmode="tel" class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                                                @error('phone') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                                            </div>
                                            <div class="sm:col-span-2">
                                                <label for="tw-email" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.email') }}</label>
                                                <input id="tw-email" type="email" wire:model="email" autocomplete="email" class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                                                @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                                            </div>
                                        </div>
                                        <div class="hidden" aria-hidden="true"><input type="text" wire:model="website" tabindex="-1" autocomplete="off"></div>
                                        <label class="flex items-start gap-3 text-sm text-stone-600">
                                            <input type="checkbox" wire:model="privacy" class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
                                            <span>{{ __('tables.public.privacy') }} <a href="{{ route('legal.privatnost') }}" class="font-medium text-brand-700 underline" target="_blank">{{ __('tables.public.privacy_link') }}</a></span>
                                        </label>
                                        @error('privacy') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                                        @if ($error)
                                            <p class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900 ring-1 ring-red-200" role="alert">{{ $error }}</p>
                                        @endif
                                        <button type="submit" wire:loading.attr="disabled" class="nt-cta w-full disabled:opacity-60">{{ __('tables.public.waitlist_cta') }}</button>
                                    </form>
                                @endif
                            @endif
                        @else
                            <div class="grid grid-cols-3 gap-2.5 sm:grid-cols-5" role="group" aria-label="{{ __('tables.public.slots_label') }}">
                                @foreach ($times as $time)
                                    <button type="button" wire:click="chooseSlot('{{ $time['key'] }}')" wire:key="t-{{ $time['key'] }}"
                                            class="nt-slot" aria-pressed="{{ $slot === $time['key'] ? 'true' : 'false' }}">
                                        {{ $time['label'] }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>

                {{-- 3. Podaci i potvrda --}}
                @if ($selected)
                    <section class="rounded-[1.75rem] bg-white p-6 sm:p-7 shadow-[0_0_0_1px_rgba(0,0,0,.05),0_10px_30px_-20px_rgba(29,29,74,.3)]">
                        <h2 class="flex items-center gap-3 font-display text-xl font-bold tracking-tight text-brand-950"><span class="flex h-8 w-8 items-center justify-center rounded-full bg-accent-600 text-sm font-bold text-white font-display">3</span>{{ __('tables.public.step_details') }}</h2>

                        <div class="mt-5 rounded-[1.4rem] bg-canvas-100 px-5 py-4">
                            <p class="text-sm text-stone-600">{{ __('tables.public.party_option', ['count' => $party]) }}</p>
                            <p class="font-display text-xl font-bold text-brand-950">{{ $selected->translatedFormat('l, d.m.Y.') }} · {{ $selected->format('H:i') }}</p>
                            <p class="text-sm text-stone-500">{{ $location->name }}</p>
                        </div>

                        <form wire:submit="submit" class="mt-5 space-y-4">
                            @if (! $patient)
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="tb-name" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.name') }}</label>
                                        <input id="tb-name" type="text" wire:model="name" autocomplete="name" required class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                                        @error('name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label for="tb-phone" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.phone') }}</label>
                                        <input id="tb-phone" type="tel" wire:model="phone" autocomplete="tel" inputmode="tel" required class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                                        @error('phone') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                            @endif
                            <div>
                                <label for="tb-email" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.email') }}</label>
                                <input id="tb-email" type="email" wire:model="email" autocomplete="email" class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                                <p class="mt-1 text-xs text-stone-500">{{ __('tables.public.email_hint') }}</p>
                                @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="tb-occasion" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.occasion') }}</label>
                                <select id="tb-occasion" wire:model="occasion" class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600 sm:w-64">
                                    <option value="">{{ __('tables.public.occasion_none') }}</option>
                                    @foreach ($occasions as $code)
                                        <option value="{{ $code }}">{{ __('tables.occasion.'.$code) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="tb-notes" class="mb-1 block text-sm font-medium text-stone-800">{{ __('tables.public.notes') }}</label>
                                <textarea id="tb-notes" wire:model="notes" rows="3" maxlength="500" class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600"></textarea>
                                <p class="mt-1 text-xs text-stone-500">{{ __('tables.public.notes_hint') }}</p>
                                @error('notes') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                            </div>
                            @if (! $patient)
                                <div class="hidden" aria-hidden="true"><input type="text" wire:model="website" tabindex="-1" autocomplete="off"></div>
                                <label class="flex items-start gap-3 text-sm text-stone-600">
                                    <input type="checkbox" wire:model="privacy" class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
                                    <span>{{ __('tables.public.privacy') }} <a href="{{ route('legal.privatnost') }}" class="font-medium text-brand-700 underline" target="_blank">{{ __('tables.public.privacy_link') }}</a></span>
                                </label>
                                @error('privacy') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                                @if ($guestMatching)
                                    <label class="flex items-start gap-3 text-sm text-stone-600">
                                        <input type="checkbox" wire:model="linkHistory" class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
                                        <span>{{ __('tables.matching.consent') }}</span>
                                    </label>
                                @endif
                            @endif

                            @if ($error)
                                <p class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900 ring-1 ring-red-200" role="alert">{{ $error }}</p>
                            @endif

                            <button type="submit" wire:loading.attr="disabled" class="nt-cta nt-cta--lg w-full disabled:opacity-60">
                                <span wire:loading.remove wire:target="submit">{{ __($autoConfirm ? 'tables.public.submit_confirm' : 'tables.public.submit_request') }}</span>
                                <span wire:loading wire:target="submit">…</span>
                            </button>
                        </form>
                    </section>
                @elseif ($error && $times !== [])
                    <p class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900 ring-1 ring-red-200" role="alert">{{ $error }}</p>
                @endif
            </div>
        @endif
    </div>
</div>
