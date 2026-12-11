<div class="mx-auto max-w-4xl px-4 sm:px-6 py-10">
    <h1 class="mb-6 text-3xl font-semibold tracking-tight text-brand-950">{{ __('ui.portal_title') }}</h1>

    @if ($notice)
        <div class="mb-6 rounded-xl border border-brand-300 bg-brand-50 px-4 py-3 text-sm text-brand-900">
            {{ $notice }}
        </div>
    @endif

    @unless ($hasPatientRecord)
        {{-- Prijavljen nalog nije vezan za klijentski identitet (npr. nalog osoblja). Ne pogađamo. --}}
        <div class="rounded-[1.75rem] bg-white px-6 py-12 text-center shadow-sm ring-1 ring-black/[.06] sm:px-12">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-700" aria-hidden="true">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/></svg>
            </span>
            <p class="mx-auto mt-5 max-w-md text-[15px] leading-relaxed text-stone-600">{{ __('ui.portal_no_patient_record') }}</p>
            <a href="{{ route('public.directory') }}" class="mt-7 inline-flex min-h-11 items-center justify-center rounded-full bg-brand-600 px-6 text-sm font-semibold text-white transition hover:bg-brand-700 transition hover:bg-brand-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                {{ __('ui.nav_find_practice') }}
            </a>
        </div>
    @else
        <nav class="flex gap-2 border-b border-stone-200 mb-6" role="tablist">
            @foreach (['appointments' => __('ui.portal_tab_appointments'), 'packages' => __('portal_self.tab_packages'), 'consents' => __('ui.portal_tab_consents'), 'messages' => __('portal_self.tab_messages'), 'access' => __('ui.portal_tab_access'), 'privacy' => __('privacy.panel_nav')] as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')" role="tab"
                        @class([
                            'px-4 py-2 text-sm font-medium border-b-2 -mb-px transition',
                            'border-brand-600 text-brand-800' => $tab === $key,
                            'border-transparent text-stone-500 hover:text-stone-800' => $tab !== $key,
                        ])>
                    {{ $label }}
                </button>
            @endforeach
        </nav>

        @if ($tab === 'appointments')
            @php
                $upcoming = array_values(array_filter($appointments, fn ($a) => $a->slot->start?->isFuture() && ! in_array($a->status->value, ['cancelled', 'no_show', 'completed'], true)));
                $past = array_values(array_filter($appointments, fn ($a) => ! in_array($a, $upcoming, true)));
                $tones = ['requested' => 'bg-amber-100 text-amber-800', 'held' => 'bg-amber-100 text-amber-800', 'confirmed' => 'bg-blue-100 text-blue-800', 'checked_in' => 'bg-cyan-100 text-cyan-800', 'in_progress' => 'bg-emerald-100 text-emerald-800', 'completed' => 'bg-stone-100 text-stone-700', 'cancelled' => 'bg-stone-100 text-stone-500', 'no_show' => 'bg-red-100 text-red-700'];
            @endphp

            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold text-stone-900">{{ __('ui.portal_upcoming') }}</h2>
                <a href="{{ route('public.directory') }}" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('ui.book_cta') }}</a>
            </div>

            @forelse ($upcoming as $appointment)
                @php
                    $tz = $appointment->location?->timezone ?? config('app.timezone');
                    $start = $appointment->slot->start?->setTimezone($tz);
                    $deadline = \App\Domain\Scheduling\PatientPortalAppointments::cancelDeadline($appointment)?->setTimezone($tz);
                @endphp
                <div class="mb-3 flex flex-wrap items-center gap-5 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-black/[.05]" wire:key="up-{{ $appointment->id }}">
                    <div class="flex h-16 w-16 shrink-0 flex-col items-center justify-center rounded-2xl bg-brand-50 text-brand-900">
                        <span class="text-[11px] font-semibold uppercase">{{ $start?->translatedFormat('M') }}</span>
                        <span class="text-2xl font-bold leading-none tabular-nums">{{ $start?->format('d') }}</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-lg font-semibold text-stone-900">{{ $start?->translatedFormat('l') }}, {{ $start?->format('H:i') }}</p>
                        <p class="text-sm text-stone-600">{{ $appointment->organization?->public_name }}@if ($appointment->location) · {{ $appointment->location->name }}@endif</p>
                        @if ($appointment->service)<p class="text-sm text-stone-500">{{ $appointment->service->name }}</p>@endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $tones[$appointment->status->value] ?? 'bg-stone-100 text-stone-700' }}">{{ __('ui.portal_status_'.$appointment->status->value) }}</span>
                        <a href="{{ route('patient.appointment.ics', ['appointment' => $appointment->id]) }}" class="rounded-xl bg-white px-3 py-2 text-sm font-medium text-stone-700 ring-1 ring-stone-200 hover:bg-stone-50">{{ __('ui.portal_add_to_calendar') }}</a>
                        @if (\App\Domain\Scheduling\PatientPortalAppointments::canCancel($appointment))
                            <button type="button" wire:click="cancelAppointment('{{ $appointment->id }}')" wire:confirm="{{ __('ui.portal_cancel_confirm') }}"
                                    class="rounded-xl px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50">{{ __('ui.portal_cancel') }}</button>
                        @elseif ($deadline)
                            <span class="text-xs text-stone-500">{{ __('ui.portal_cancel_call') }}</span>
                        @endif
                    </div>
                    @if ($deadline && $deadline->isFuture())
                        <p class="w-full text-xs text-stone-400">{{ __('ui.portal_cancel_until', ['time' => $deadline->format('d.m. H:i')]) }}</p>
                    @endif
                </div>
            @empty
                <div class="rounded-2xl bg-white p-8 text-center ring-1 ring-black/[.05]">
                    <p class="text-stone-600">{{ __('ui.portal_no_upcoming') }}</p>
                </div>
            @endforelse

            @if ($past !== [])
                <h2 class="mb-4 mt-10 text-lg font-semibold text-stone-900">{{ __('ui.portal_past') }}</h2>
                <div class="divide-y divide-stone-100 rounded-2xl bg-white ring-1 ring-black/[.05]">
                    @foreach ($past as $appointment)
                        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5" wire:key="past-{{ $appointment->id }}">
                            <div>
                                <p class="font-medium text-stone-800">{{ $appointment->slot->start?->setTimezone($appointment->location?->timezone ?? config('app.timezone'))->format('d.m.Y. H:i') ?? '—' }}</p>
                                <p class="text-sm text-stone-500">{{ $appointment->organization?->public_name }}@if ($appointment->service) · {{ $appointment->service->name }}@endif</p>
                            </div>
                            <span class="flex items-center gap-2">
                                @if ($appointment->status->value === 'completed' && ! in_array($appointment->id, $reviewedIds, true))
                                    <a href="{{ app(\App\Domain\Scheduling\PostVisitService::class)->link($appointment) }}" class="rounded-lg bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700 ring-1 ring-amber-200 hover:bg-amber-100">★ {{ __('ui.portal_rate') }}</a>
                                @endif
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $tones[$appointment->status->value] ?? 'bg-stone-100 text-stone-700' }}">{{ __('ui.portal_status_'.$appointment->status->value) }}</span>
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif

        @elseif ($tab === 'packages')
            {{-- Paketi i avansi: samo za citanje (RLS: patient_own_read), izmjene i povrat radi biznis. --}}
            <p class="mb-4 text-sm text-stone-600">{{ __('portal_self.readonly_note') }}</p>

            <h2 class="mb-3 text-lg font-semibold text-stone-900">{{ __('portal_self.packages_title') }}</h2>
            @forelse ($packages as $package)
                <div class="mb-3 rounded-xl border border-stone-200 bg-white px-4 py-3" wire:key="pkg-{{ $package->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-medium text-stone-900">{{ $package->name }}</p>
                            <p class="text-sm text-stone-600">{{ $package->organization?->public_name }}</p>
                            <p class="mt-1 text-sm text-stone-700">{{ __('portal_self.package_remaining', ['remaining' => $package->sessions_remaining, 'total' => $package->sessions_total]) }}@if ($package->expires_at) · {{ __('portal_self.package_expires', ['date' => $package->expires_at->format('d.m.Y.')]) }}@endif</p>
                        </div>
                        <span class="rounded-full bg-stone-100 px-2.5 py-1 text-xs font-semibold text-stone-700">{{ __('portal_self.package_status_'.$package->status->value) }}</span>
                    </div>
                    @if ($package->redemptions->isNotEmpty())
                        <details class="mt-3 text-sm">
                            <summary class="cursor-pointer text-stone-600">{{ __('portal_self.history_title') }}</summary>
                            <ul class="mt-2 divide-y divide-stone-100">
                                @foreach ($package->redemptions as $redemption)
                                    <li class="flex justify-between gap-3 py-1.5 text-stone-700"><span>{{ __('portal_self.redemption_'.$redemption->type) }}</span><span class="text-stone-500">{{ $redemption->created_at->format('d.m.Y.') }} · {{ $redemption->balance_after }}</span></li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            @empty
                <p class="text-stone-600">{{ __('portal_self.packages_none') }}</p>
            @endforelse

            <h2 class="mb-3 mt-8 text-lg font-semibold text-stone-900">{{ __('portal_self.deposits_title') }}</h2>
            @forelse ($deposits as $deposit)
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-stone-200 bg-white px-4 py-3" wire:key="dep-{{ $deposit->id }}">
                    <div>
                        <p class="font-medium text-stone-900">{{ number_format((float) $deposit->amount, 2, ',', '.') }} {{ $deposit->currency }}</p>
                        <p class="text-sm text-stone-600">{{ $deposit->organization?->public_name }}@if ($deposit->appointment?->slot->start) · {{ $deposit->appointment->slot->start->setTimezone(config('app.timezone'))->format('d.m.Y. H:i') }}@endif</p>
                    </div>
                    <span class="rounded-full bg-stone-100 px-2.5 py-1 text-xs font-semibold text-stone-700">{{ __('portal_self.deposit_status_'.$deposit->status->value) }}</span>
                </div>
            @empty
                <p class="text-stone-600">{{ __('portal_self.deposits_none') }}</p>
            @endforelse

        @elseif ($tab === 'messages')
            <p class="mb-4 text-sm text-stone-600">{{ __('portal_self.marketing_intro') }}</p>

            @forelse ($marketing as $entry)
                <div class="mb-3 rounded-xl border border-stone-200 bg-white px-4 py-3" wire:key="mk-{{ $entry['organization']->id }}">
                    <p class="font-medium text-stone-900">{{ $entry['organization']->public_name }}</p>
                    <ul class="mt-2 divide-y divide-stone-100">
                        @foreach ($entry['consents'] as $purpose => $consent)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-2 text-sm">
                                <span class="text-stone-800">{{ __('portal_self.purpose_'.$purpose) }}
                                    <span class="block text-xs text-stone-500">{{ $consent ? __('portal_self.marketing_given', ['date' => $consent->granted_at->format('d.m.Y.')]) : __('portal_self.marketing_off') }}</span>
                                </span>
                                @if ($consent)
                                    <button type="button" wire:click="revokeMarketing('{{ $entry['organization']->id }}', '{{ $purpose }}')" class="rounded-lg px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50">{{ __('portal_self.marketing_revoke') }}</button>
                                @else
                                    <button type="button" wire:click="grantMarketing('{{ $entry['organization']->id }}', '{{ $purpose }}')" class="rounded-lg bg-brand-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-700">{{ __('portal_self.marketing_grant') }}</button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <p class="text-stone-600">{{ __('portal_self.marketing_none') }}</p>
            @endforelse

        @elseif ($tab === 'consents')
            {{-- Klijent sam dijeli istoriju sa biznisom (consent_grant, "svi moji izvori"). --}}

            <p class="text-sm text-stone-600 mb-4">{{ __('ui.portal_consents_intro') }}</p>

            @forelse ($consents as $consent)
                <div class="rounded-xl border border-stone-200 bg-white px-4 py-3 mb-3">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="font-medium text-stone-900">{{ $consent->recipientOrganization?->public_name ?? '—' }}</p>
                            <p class="text-sm text-stone-600 mt-1">
                                {{ collect($consent->scopes)->map(fn ($sc) => \Illuminate\Support\Facades\Lang::has('ui.portal_scope_'.$sc) ? __('ui.portal_scope_'.$sc) : $sc)->implode(', ') }}
                            </p>
                            <p class="text-xs text-stone-500 mt-1">
                                {{ $consent->valid_from->format('d.m.Y.') }}
                                @if ($consent->valid_until) – {{ $consent->valid_until->format('d.m.Y.') }} @endif
                            </p>
                        </div>
                        <div class="text-right shrink-0">
                            <span class="text-xs rounded-full bg-stone-100 px-2 py-0.5 text-stone-700">{{ $consent->status->value }}</span>
                            @if ($consent->revoked_at === null)
                                <button type="button" wire:click="revokeConsent('{{ $consent->id }}')"
                                        wire:confirm="{{ __('ui.portal_consent_revoke_confirm') }}"
                                        class="block mt-2 text-sm text-red-700 underline">
                                    {{ __('ui.portal_consent_revoke') }}
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <p class="text-stone-600">{{ __('ui.portal_no_consents') }}</p>
            @endforelse

        @elseif ($tab === 'privacy')
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-stone-50 px-4 py-3">
                <p class="text-sm font-medium text-stone-800">{{ __('privacy.portal_export_title') }}</p>
                <a href="{{ route('patient.data-download') }}" class="shrink-0 rounded-lg bg-brand-950 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">{{ __('privacy.portal_export_button') }}</a>
            </div>

            <div class="rounded-xl border border-stone-200 bg-white px-4 py-4">
                <h2 class="font-semibold text-stone-900">{{ __('privacy.portal_delete_title') }}</h2>
                @if ($pendingDeletion?->status === 'scheduled')
                    <p class="mt-2 text-sm text-stone-600">{{ __('privacy.portal_delete_scheduled', ['date' => $pendingDeletion->scheduled_for?->timezone(config('app.display_timezone', 'UTC'))->format('d.m.Y.')]) }}</p>
                    <button type="button" wire:click="cancelDeletion" class="mt-3 rounded-lg bg-brand-950 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">{{ __('privacy.portal_delete_cancel') }}</button>
                @else
                    <p class="mt-2 text-sm text-stone-600">{{ __('privacy.portal_delete_intro', ['days' => \App\Domain\Privacy\AccountDeletionService::graceDays()]) }}</p>
                    <label class="mt-3 block text-sm text-stone-700" for="deleteConfirmation">{{ __('privacy.portal_delete_phrase', ['phrase' => \App\Domain\Privacy\AccountDeletionService::CONFIRMATION_PHRASE]) }}</label>
                    <input id="deleteConfirmation" type="text" wire:model="deleteConfirmation" autocomplete="off" class="mt-1 w-full max-w-xs rounded-lg border border-stone-300 px-3 py-2">
                    @if ($deleteError)
                        <p class="mt-2 text-sm text-red-700" role="alert">{{ $deleteError }}</p>
                    @endif
                    <button type="button" wire:click="requestDeletion" class="mt-3 rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">{{ __('privacy.portal_delete_submit') }}</button>
                @endif
            </div>

        @else
            {{-- Klijent mora moći vidjeti ko je pristupao njegovim podacima. --}}
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-stone-50 px-4 py-3">
                <p class="text-sm text-stone-600">{{ __('ui.portal_access_intro') }}</p>
                <a href="{{ route('patient.data-download') }}" class="shrink-0 rounded-lg bg-brand-950 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">{{ __('ui.portal_download_data') }}</a>
            </div>

            @forelse ($accessLog as $entry)
                <div class="flex items-baseline justify-between gap-4 border-b border-stone-100 py-2 text-sm">
                    <span class="text-stone-800">{{ $entry->actingOrganization?->public_name ?? '—' }}</span>
                    <span class="text-stone-600">{{ $entry->action }}</span>
                    <span class="text-stone-500 shrink-0">{{ $entry->occurred_at->format('d.m.Y. H:i') }}</span>
                </div>
            @empty
                <p class="text-stone-600">{{ __('ui.portal_no_access') }}</p>
            @endforelse
        @endif
    @endunless
</div>
