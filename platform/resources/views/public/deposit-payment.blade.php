<x-layouts.public :title="__('deposit_page.title')">
    <section class="bg-canvas-100 min-h-[70vh] flex items-start justify-center px-4 py-16 sm:py-24">
        <div class="w-full max-w-md">
            <div class="rounded-[1.75rem] bg-white p-8 shadow-[0_0_0_1px_rgba(0,0,0,.05),0_24px_60px_-24px_rgba(29,29,74,.25)]">
                <p class="text-sm font-semibold text-accent-600">{{ __('deposit_page.title') }}</p>
                <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-brand-950">{{ $organization->public_name ?? $organization->legal_name }}</h1>
                <p class="mt-1 text-stone-600 tabular-nums">{{ $appointment->slot->start->setTimezone($appointment->location->timezone ?? 'UTC')->format('d.m.Y. H:i') }}</p>

                @if ($paid)
                    <div class="mt-6 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ __('deposit_page.paid') }}</div>
                @elseif ($redirect)
                    <p class="mt-6 text-3xl font-bold text-brand-950 tabular-nums">{{ $amount }}</p>
                    <p class="mt-2 text-sm text-stone-600">{{ __('deposit_page.hold_until', ['until' => $until]) }}</p>
                    <p class="mt-1 text-sm text-stone-500">{{ __('ui.book_deposit_policy', ['hours' => $hours]) }}</p>
                    <form method="{{ $redirect->method }}" action="{{ $redirect->url }}" class="mt-6">
                        @foreach ($redirect->fields as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <button type="submit" class="w-full rounded-2xl bg-brand-950 px-5 py-4 text-base font-semibold text-white transition hover:bg-brand-800">{{ __('ui.book_deposit_pay') }}</button>
                    </form>
                    <p class="mt-4 text-xs text-stone-500">{{ __('deposit_page.confirm_note') }}</p>
                @else
                    <div class="mt-6 rounded-2xl bg-stone-100 px-4 py-3 text-sm font-semibold text-stone-700">{{ __('deposit_page.unavailable') }}</div>
                @endif
            </div>
        </div>
    </section>
</x-layouts.public>
