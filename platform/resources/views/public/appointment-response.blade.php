@php
    $tz = $appointment->location->timezone ?? config('app.timezone');
    $start = $appointment->slot->start?->setTimezone((string) $tz);
    $expires = $appointment->slot->start;
    $params = ['organization' => $organization->id, 'appointment' => $appointment->id];
    $confirmUrl = $expires ? URL::temporarySignedRoute('appointment.respond.confirm', $expires, $params) : null;
    $cancelUrl = $expires ? URL::temporarySignedRoute('appointment.respond.cancel', $expires, $params) : null;
    $address = $appointment->location ? trim(($appointment->location->street ?? '').', '.($appointment->location->city ?? ''), ', ') : '';
@endphp

<x-layouts.public :title="__('ui.respond_title')">
    <section class="bg-canvas-100 min-h-[70vh] flex items-start justify-center px-4 py-16 sm:py-24">
        <div class="w-full max-w-md">
            <div class="rounded-[1.75rem] bg-white p-8 shadow-[0_0_0_1px_rgba(0,0,0,.05),0_24px_60px_-24px_rgba(29,29,74,.25)]">
                <p class="text-sm font-semibold text-accent-600">{{ __('ui.respond_title') }}</p>
                @if ($start)
                    <h1 class="mt-3 text-3xl font-extrabold tracking-tight text-brand-950 tabular-nums">{{ $start->format('d.m.Y.') }}</h1>
                    <p class="text-5xl font-bold tracking-tight text-brand-950 tabular-nums">{{ $start->format('H:i') }}</p>
                @endif
                <div class="mt-5 border-t border-stone-100 pt-5 text-stone-600">
                    <p class="font-semibold text-brand-950">{{ $organization->public_name ?? $organization->legal_name }}</p>
                    @if ($address !== '')
                        <p class="text-sm">{{ $address }}</p>
                    @endif
                </div>

                @if (! empty($meetingUrl))
                    <a href="{{ $meetingUrl }}" rel="noopener" class="mt-6 block w-full rounded-2xl bg-blue-600 px-5 py-4 text-center text-base font-semibold text-white transition hover:bg-blue-700 active:scale-[.98]">{{ __('growth.meeting.join') }}</a>
                @endif

                @if ($state === 'rescheduled')
                    <div class="mt-6 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ __('growth.respond.rescheduled') }}</div>
                @endif

                @if ($state === 'confirmed' || ($appointment->patient_confirmed_at !== null && $state === null && $canRespond))
                    <div class="mt-6 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">
                        {{ $state === 'confirmed' ? __('ui.respond_confirmed') : __('ui.respond_already') }}
                    </div>
                @elseif ($state === 'cancelled')
                    <div class="mt-6 rounded-2xl bg-stone-100 px-4 py-3 text-sm font-semibold text-stone-700">{{ __('ui.respond_cancelled') }}</div>
                @endif

                @if ($canRespond && $state === null)
                    <p class="mt-6 text-lg font-semibold text-brand-950">{{ __('ui.respond_question') }}</p>
                    <div class="mt-4 flex flex-col gap-3">
                        @if ($appointment->patient_confirmed_at === null)
                            <form method="post" action="{{ $confirmUrl }}">
                                @csrf
                                <button type="submit" class="w-full rounded-2xl bg-brand-950 px-5 py-4 text-base font-semibold text-white transition hover:bg-brand-800 active:scale-[.98]">{{ __('ui.respond_confirm') }}</button>
                            </form>
                        @endif
                        @if ($rescheduleUrl)
                            <a href="{{ $rescheduleUrl }}" class="w-full rounded-2xl bg-white px-5 py-4 text-center text-base font-semibold text-brand-950 ring-1 ring-stone-200 transition hover:bg-stone-50 active:scale-[.98]">{{ __('growth.respond.reschedule') }}</a>
                        @endif
                        @if ($canCancel)
                            <form method="post" action="{{ $cancelUrl }}" onsubmit="return confirm(@js(__('ui.respond_cancel_confirm')))">
                                @csrf
                                <button type="submit" class="w-full rounded-2xl bg-white px-5 py-4 text-base font-semibold text-red-600 ring-1 ring-stone-200 transition hover:bg-red-50 active:scale-[.98]">{{ __('ui.respond_cancel') }}</button>
                            </form>
                        @else
                            <p class="text-sm text-stone-500">{{ __('growth.respond.cancel_blocked') }}</p>
                        @endif
                    </div>
                @elseif (! $canRespond && $state === null)
                    <p class="mt-6 text-sm text-stone-500">{{ __('ui.respond_unavailable') }}</p>
                @endif
            </div>
        </div>
    </section>
</x-layouts.public>
