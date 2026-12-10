<x-layouts.public :title="__('ui.review_title')">
    <div class="bg-canvas-100 min-h-[70vh]">
        <div class="mx-auto max-w-xl px-4 py-14">
            <div class="rounded-[1.75rem] bg-white p-8 shadow-sm ring-1 ring-black/[.04]">
                <p class="text-sm font-semibold text-brand-700">{{ $practice }}</p>
                @if ($existing)
                    <div class="mt-4 text-center">
                        <p class="text-4xl text-amber-400">{{ str_repeat('★', $existing->rating) }}<span class="text-stone-200">{{ str_repeat('★', 5 - $existing->rating) }}</span></p>
                        <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-brand-950">{{ __('ui.review_thanks') }}</h1>
                        <p class="mt-2 text-stone-600">{{ __('ui.review_thanks_body') }}</p>
                        @if ($googleUrl)
                            <a href="{{ $googleUrl }}" target="_blank" rel="noopener" class="mt-6 inline-flex items-center gap-2 rounded-2xl bg-brand-950 px-6 py-3.5 text-sm font-semibold text-white">⭐ {{ __('ui.review_google') }}</a>
                        @endif
                    </div>
                @else
                    <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-brand-950">{{ __('ui.review_title') }}</h1>
                    <p class="mt-1 text-stone-500">{{ __('ui.review_visit_on', ['date' => $date]) }}</p>
                    <form method="POST" action="{{ $action }}" class="mt-6 space-y-5" x-data="{ rating: 0, hover: 0 }">
                        @csrf
                        <input type="hidden" name="rating" x-model="rating">
                        <div class="flex justify-center gap-2" role="radiogroup" aria-label="{{ __('ui.review_rating') }}">
                            @for ($i = 1; $i <= 5; $i++)
                                <button type="button" role="radio" :aria-checked="rating === {{ $i }}" aria-label="{{ $i }}"
                                        x-on:click="rating = {{ $i }}" x-on:mouseenter="hover = {{ $i }}" x-on:mouseleave="hover = 0"
                                        class="text-5xl transition" :class="(hover || rating) >= {{ $i }} ? 'text-amber-400 scale-110' : 'text-stone-200'">★</button>
                            @endfor
                        </div>
                        @error('rating')<p class="text-center text-sm text-red-700">{{ __('ui.review_pick_stars') }}</p>@enderror
                        <textarea name="comment" rows="3" maxlength="1000" placeholder="{{ __('ui.review_comment') }}" class="w-full rounded-2xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600"></textarea>
                        <button type="submit" :disabled="rating === 0" class="w-full rounded-2xl bg-brand-950 px-6 py-4 font-semibold text-white disabled:opacity-40">{{ __('ui.review_submit') }}</button>
                        <p class="text-center text-xs text-stone-400">{{ __('ui.review_note') }}</p>
                    </form>
                @endif
            </div>

            @if ($aftercare)
                <div class="mt-4 rounded-[1.75rem] bg-white p-8 shadow-sm ring-1 ring-black/[.04]">
                    <h2 class="text-lg font-semibold text-brand-950">{{ __('ui.review_aftercare') }}</h2>
                    <p class="mt-2 whitespace-pre-line text-stone-700">{{ $aftercare }}</p>
                </div>
            @endif
        </div>
    </div>
</x-layouts.public>
