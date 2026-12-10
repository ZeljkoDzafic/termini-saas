<x-layouts.public :title="__('signup.verify_title')">
    <div class="bg-canvas-100 min-h-[60vh]">
        <div class="mx-auto max-w-md px-4 py-16">
            <div class="rounded-[1.75rem] bg-white p-8 text-center shadow-sm ring-1 ring-black/[.04]">
                @if ($token)
                    <h1 class="text-2xl font-extrabold tracking-tight text-brand-950">{{ __('signup.verify_title') }}</h1>
                    <p class="mt-3 text-stone-600">{{ __('signup.verify_body') }}</p>
                    <form method="POST" action="{{ route('signup.complete', ['token' => $token]) }}" class="mt-6">
                        @csrf
                        <button type="submit" class="w-full rounded-2xl bg-brand-950 px-6 py-3.5 text-base font-semibold text-white hover:bg-brand-800">{{ __('signup.verify_submit') }}</button>
                    </form>
                @else
                    <h1 class="text-2xl font-extrabold tracking-tight text-brand-950">{{ __('signup.verify_failed_title') }}</h1>
                    <p class="mt-3 text-stone-600">{{ __($error === 'exists' ? 'signup.verify_exists' : 'signup.verify_invalid') }}</p>
                @endif
            </div>
        </div>
    </div>
</x-layouts.public>
