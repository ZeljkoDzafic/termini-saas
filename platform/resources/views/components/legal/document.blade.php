@props(['page', 'title', 'description' => null])
@php
    $reviewed = (bool) config('legal.reviewed');
@endphp
<x-layouts.public :title="$title" :description="$description" :noindex="! $reviewed">
    <section class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-14">
        @unless($reviewed)
            <div class="mb-8 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note" data-legal-draft-banner>
                <strong>{{ __('legal.banner_title') }}</strong>
                <span>{{ __('legal.banner_text', ['pending' => config('legal.pending_tag')]) }}</span>
            </div>
        @endunless
        <nav class="mb-8 flex flex-wrap gap-x-5 gap-y-2 text-sm" aria-label="{{ __('legal.nav_label') }}">
            @foreach(\App\Support\Legal\LegalPages::keys() as $key)
                <a href="{{ \App\Support\Legal\LegalPages::url($key) }}" @if($key === $page) aria-current="page" class="font-bold text-brand-950" @else class="text-brand-700 underline" @endif>{{ __('legal.nav.'.$key) }}</a>
            @endforeach
        </nav>
        {{ $slot }}
        <p class="mt-12 text-xs text-stone-500">{{ __('legal.version_line', ['version' => config('legal.version'), 'date' => config('legal.updated_at')]) }}</p>
    </section>
</x-layouts.public>
