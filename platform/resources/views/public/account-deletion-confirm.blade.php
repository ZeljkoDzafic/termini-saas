<x-layouts.public :title="__('privacy.page_title')">
    <div class="bg-canvas-100 min-h-[60vh]">
        <div class="mx-auto max-w-md px-4 py-16">
            <div class="rounded-[1.75rem] bg-white p-8 shadow-sm ring-1 ring-black/[.04]">
                <h1 class="text-2xl font-extrabold tracking-tight text-brand-950">{{ __('privacy.confirm_title') }}</h1>
                <p class="mt-3 text-stone-600">{{ __('privacy.confirm_body_'.$kind) }}</p>
                <p class="mt-3 text-stone-600">{{ __('privacy.confirm_grace', ['days' => $days]) }}</p>
                <form method="POST" action="{{ request()->fullUrl() }}" class="mt-6">
                    @csrf
                    <button type="submit" class="w-full rounded-2xl bg-red-700 px-6 py-3.5 text-base font-semibold text-white hover:bg-red-800">{{ __('privacy.confirm_submit') }}</button>
                </form>
            </div>
        </div>
    </div>
</x-layouts.public>
