<x-layouts.public :title="__('marketing.optout_title')">
    <div class="bg-canvas-100 min-h-[60vh]">
        <div class="mx-auto max-w-md px-4 py-16">
            <div class="rounded-[1.75rem] bg-white p-8 text-center shadow-sm ring-1 ring-black/[.04]">
                <h1 class="text-2xl font-extrabold tracking-tight text-brand-950">{{ __('marketing.optout_title') }}</h1>
                @if ($done)
                    <p class="mt-3 text-stone-600" role="status">{{ __('marketing.optout_done', ['practice' => $organization]) }}</p>
                @else
                    <p class="mt-3 text-stone-600">{{ __('marketing.optout_body', ['practice' => $organization]) }}</p>
                    <form method="POST" action="{{ request()->fullUrl() }}" class="mt-6">
                        @csrf
                        <button type="submit" class="w-full rounded-2xl bg-brand-950 px-6 py-3.5 text-base font-semibold text-white hover:bg-brand-800">{{ __('marketing.optout_submit') }}</button>
                    </form>
                @endif
                @if ($bookUrl)
                    <a href="{{ $bookUrl }}" class="mt-4 inline-block text-sm font-semibold text-brand-700 underline">{{ __('marketing.optout_book', ['practice' => $organization]) }}</a>
                @endif
                <p class="mt-6 text-xs text-stone-500">{{ __('marketing.optout_page_hint') }}</p>
            </div>
        </div>
    </div>
</x-layouts.public>
