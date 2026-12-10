<x-layouts.public :title="__('privacy.page_title')">
    <div class="bg-canvas-100 min-h-[60vh]">
        <div class="mx-auto max-w-md px-4 py-16">
            <div class="rounded-[1.75rem] bg-white p-8 shadow-sm ring-1 ring-black/[.04]">
                @if ($state === 'scheduled')
                    <h1 class="text-2xl font-extrabold tracking-tight text-brand-950">{{ __('privacy.scheduled_title') }}</h1>
                    <p class="mt-3 text-stone-600">{{ __('privacy.scheduled_body', ['date' => $date]) }}</p>
                @elseif ($state === 'cancelled')
                    <h1 class="text-2xl font-extrabold tracking-tight text-brand-950">{{ __('privacy.cancelled_title') }}</h1>
                    <p class="mt-3 text-stone-600">{{ __('privacy.cancelled_body') }}</p>
                @elseif ($state === 'blocked')
                    <h1 class="text-2xl font-extrabold tracking-tight text-brand-950">{{ __('privacy.blocked_title') }}</h1>
                    <p class="mt-3 text-stone-600">{{ __('privacy.blocked_'.($reason ?? 'upcoming_appointments')) }}</p>
                @else
                    <h1 class="text-2xl font-extrabold tracking-tight text-brand-950">{{ __('privacy.invalid_title') }}</h1>
                    <p class="mt-3 text-stone-600">{{ __('privacy.invalid_body') }}</p>
                @endif
            </div>
        </div>
    </div>
</x-layouts.public>
