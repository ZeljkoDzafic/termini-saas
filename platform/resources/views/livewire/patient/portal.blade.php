<div class="mx-auto max-w-4xl px-4 sm:px-6 py-10">
    <h1 class="mb-6 text-3xl font-semibold tracking-tight text-brand-950">{{ __('ui.portal_title') }}</h1>

    @if ($notice)
        <div class="mb-6 rounded-xl border border-brand-300 bg-brand-50 px-4 py-3 text-sm text-brand-900">
            {{ $notice }}
        </div>
    @endif

    @unless ($hasPatientRecord)
        {{-- Prijavljen nalog nije vezan za pacijentski identitet (npr. nalog osoblja). Ne pogađamo. --}}
        <div class="rounded-3xl bg-white px-6 py-12 text-center shadow-sm ring-1 ring-black/[.06] sm:px-12">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-700" aria-hidden="true">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/></svg>
            </span>
            <p class="mx-auto mt-5 max-w-md text-[15px] leading-relaxed text-stone-600">{{ __('ui.portal_no_patient_record') }}</p>
            <a href="{{ route('public.directory') }}" class="mt-7 inline-flex min-h-11 items-center justify-center rounded-full bg-brand-950 px-6 text-sm font-semibold text-white transition hover:bg-brand-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                {{ __('ui.nav_find_practice') }}
            </a>
        </div>
    @else
        <nav class="flex gap-2 border-b border-stone-200 mb-6" role="tablist">
            @foreach (['appointments' => __('ui.portal_tab_appointments'), 'teeth' => __('ui.portal_tab_teeth'), 'consents' => __('ui.portal_tab_consents'), 'access' => __('ui.portal_tab_access')] as $key => $label)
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
                <a href="{{ route('public.directory') }}" class="rounded-xl bg-brand-950 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">{{ __('ui.book_cta') }}</a>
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

        @elseif ($tab === 'teeth' && $teeth)
            @foreach ($plans as $plan)
                <div class="mb-6 rounded-2xl bg-gradient-to-br from-brand-50 to-white p-6 ring-1 ring-brand-200" wire:key="plan-{{ $plan['id'] }}">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-brand-700">{{ __('ui.portal_plan_proposed') }} · {{ $plan['practice'] }}</p>
                            <h3 class="mt-1 text-lg font-semibold text-stone-900">{{ $plan['title'] }}</h3>
                            <p class="text-xs text-stone-500">{{ $plan['created'] }}</p>
                        </div>
                        @if ($plan['estimate'] !== null)
                            <div class="text-right">
                                <p class="text-xs text-stone-500">{{ __('ui.portal_plan_estimate') }}</p>
                                <p class="text-2xl font-bold tabular-nums text-stone-900">{{ number_format((float) $plan['estimate'], 2, ',', '.') }} {{ $plan['currency'] === 'BAM' ? 'KM' : $plan['currency'] }}</p>
                            </div>
                        @endif
                    </div>
                    @if ($plan['procedures'] !== [])
                        <ul class="mt-4 list-inside list-disc space-y-1 text-sm text-stone-700">
                            @foreach ($plan['procedures'] as $procedure)<li>{{ $procedure }}</li>@endforeach
                        </ul>
                    @endif
                    <div class="mt-5 flex flex-wrap items-center gap-3">
                        <button type="button" wire:click="acceptPlan('{{ $plan['id'] }}')" wire:confirm="{{ __('ui.portal_plan_accept_confirm') }}" class="rounded-xl bg-brand-950 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-800">{{ __('ui.portal_plan_accept') }}</button>
                        <span class="text-xs text-stone-500">{{ __('ui.portal_plan_note') }}</span>
                    </div>
                </div>
            @endforeach
            <p class="mb-4 text-sm text-stone-600">{{ __('ui.portal_teeth_intro') }}</p>
            <div class="overflow-x-auto rounded-2xl bg-white p-4 shadow-sm ring-1 ring-black/[.05]">
                <x-odontogram.teeth class="min-w-[640px]" :teeth="$teeth['visual']" />
            </div>
            <div class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-xs text-stone-500">
                @foreach (\App\Domain\Clinical\Odontogram\OdontogramFinding::cases() as $item)
                    <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background: {{ $item->color() }}"></span>{{ $item->label() }}</span>
                @endforeach
            </div>
            <h2 class="mb-3 mt-8 text-lg font-semibold text-stone-900">{{ __('ui.portal_teeth_history') }}</h2>
            <div class="divide-y divide-stone-100 rounded-2xl bg-white ring-1 ring-black/[.05]">
                @forelse ($teeth['history'] as $row)
                    <div class="flex flex-wrap items-center gap-3 px-5 py-3">
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-stone-100 text-sm font-bold tabular-nums">{{ $row['tooth'] }}</span>
                        <span class="flex-1 text-sm text-stone-800">{{ $row['label'] }}@if ($row['status'] !== '')<span class="text-stone-500"> · {{ __('practice.odontogram.status_'.$row['status']) }}</span>@endif</span>
                        <span class="text-xs text-stone-500">{{ $row['date'] }} · {{ $row['practice'] }}</span>
                    </div>
                @empty
                    <p class="px-5 py-8 text-center text-sm text-stone-500">{{ __('ui.portal_teeth_empty') }}</p>
                @endforelse
            </div>

        @elseif ($tab === 'consents')
            {{-- Pacijent sam dijeli istoriju sa ordinacijom (consent_grant, "svi moji izvori"). --}}
            <form wire:submit="shareChart" class="mb-8 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-black/[.06] sm:p-8">
                <h2 class="text-xl font-semibold tracking-tight text-brand-950">{{ __('ui.portal_share_title') }}</h2>
                <p class="mt-2 text-[15px] leading-relaxed text-stone-600">{{ __('ui.portal_share_intro') }}</p>

                <label for="share-org" class="mt-6 block text-sm font-medium text-stone-800">{{ __('ui.portal_share_practice') }}</label>
                <select id="share-org" wire:model="shareOrganizationId" required class="dh-select mt-2 block min-h-11 w-full rounded-xl border-stone-300 text-base">
                    <option value="">{{ __('ui.portal_share_choose') }}</option>
                    @foreach ($shareOptions as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>

                <fieldset class="mt-6">
                    <legend class="text-sm font-medium text-stone-800">{{ __('ui.portal_share_what') }}</legend>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                        @foreach (\App\Domain\Consent\SharedHistoryReader::SCOPES as $scope)
                            <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl bg-canvas-100 px-4 text-[15px] text-stone-800">
                                <input type="checkbox" wire:model="shareScopes" value="{{ $scope }}" class="h-5 w-5 rounded border-stone-300 text-brand-700">
                                {{ __('ui.portal_scope_'.$scope) }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <label for="share-duration" class="mt-6 block text-sm font-medium text-stone-800">{{ __('ui.portal_share_duration') }}</label>
                <select id="share-duration" wire:model="shareDuration" class="dh-select mt-2 block min-h-11 w-full rounded-xl border-stone-300 text-base sm:w-72">
                    @foreach (['30', '90', '365', 'revoke'] as $d)
                        <option value="{{ $d }}">{{ __('ui.portal_share_duration_'.$d) }}</option>
                    @endforeach
                </select>

                <p class="mt-6 text-sm text-stone-500">{{ __('ui.portal_share_note') }}</p>
                <button type="submit" class="mt-4 inline-flex min-h-11 items-center rounded-full bg-brand-950 px-6 text-sm font-semibold text-white transition hover:bg-brand-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">{{ __('ui.portal_share_submit') }}</button>
            </form>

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

        @else
            {{-- Ustav §4: pacijent mora moći vidjeti ko je pristupao njegovim podacima. --}}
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
