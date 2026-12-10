<x-layouts.public :title="__('privacy.page_title')">
    <div class="bg-canvas-100 min-h-[60vh]">
        <div class="mx-auto max-w-md px-4 py-16">
            <div class="rounded-[1.75rem] bg-white p-8 shadow-sm ring-1 ring-black/[.04]">
                <h1 class="text-2xl font-extrabold tracking-tight text-brand-950">{{ __('privacy.page_title') }}</h1>
                @if ($sent)
                    <p class="mt-3 text-stone-600" role="status">{{ __('privacy.sent_body') }}</p>
                @else
                    <p class="mt-3 text-stone-600">{{ __('privacy.page_intro', ['days' => \App\Domain\Privacy\AccountDeletionService::graceDays()]) }}</p>
                    <form method="POST" action="{{ route('account-deletion.request') }}" class="mt-6 space-y-4">
                        @csrf
                        <label class="block text-sm font-medium text-stone-700" for="email">{{ __('privacy.email_label') }}</label>
                        <input id="email" name="email" type="email" required autocomplete="email" maxlength="254" value="{{ old('email') }}" class="w-full rounded-xl border border-stone-300 px-4 py-3">
                        @error('email')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                        <button type="submit" class="w-full rounded-2xl bg-brand-950 px-6 py-3.5 text-base font-semibold text-white hover:bg-brand-800">{{ __('privacy.submit') }}</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</x-layouts.public>
