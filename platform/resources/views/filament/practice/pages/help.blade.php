<x-filament-panels::page>
    <div class="dh-card" style="padding: 1.5rem;">
        <form wire:submit="ask" class="flex flex-col gap-3 sm:flex-row">
            <input type="search" wire:model.live.debounce.300ms="q" maxlength="500" placeholder="{{ __('practice.help.placeholder') }}"
                   class="flex-1 rounded-xl border-gray-300 px-4 py-3 text-base dark:border-gray-600 dark:bg-gray-800">
            @if ($aiEnabled)
                <x-filament::button type="submit" icon="heroicon-o-sparkles" size="lg">{{ __('practice.help.ask') }}</x-filament::button>
            @endif
        </form>
        <p class="mt-2 text-xs text-gray-500">{{ $aiEnabled ? __('practice.help.ai_note') : __('practice.help.search_note') }}</p>

        <div wire:loading wire:target="ask" class="mt-4 text-sm text-gray-500">…</div>
        @if ($answer)
            <div class="mt-4 rounded-xl bg-primary-50 p-4 text-sm leading-relaxed text-gray-900 ring-1 ring-primary-100 dark:bg-white/5 dark:text-gray-100 dark:ring-white/10">
                <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-primary-700">✨ {{ __('practice.help.answer') }}</p>
                <div class="whitespace-pre-line">{{ $answer }}</div>
                @if ($sources !== [])<p class="mt-3 text-xs text-gray-500">{{ __('practice.help.sources') }}: {{ implode(', ', $sources) }}</p>@endif
            </div>
        @endif
    </div>

    <div class="space-y-3">
        @forelse ($articles as $article)
            <div class="dh-card" wire:key="help-{{ $article['slug'] }}">
                <button type="button" wire:click="toggle('{{ $article['slug'] }}')" class="flex w-full items-center justify-between px-6 py-4 text-left">
                    <span class="text-base font-semibold text-gray-950 dark:text-white">{{ $article['title'] }}</span>
                    <span class="text-gray-400">{{ $open === $article['slug'] ? '−' : '+' }}</span>
                </button>
                @if ($open === $article['slug'] || trim($q) !== '')
                    <div class="prose prose-sm max-w-none px-6 pb-5 text-gray-700 dark:text-gray-300 [&_li]:my-1 [&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5">{!! $article['html'] !!}</div>
                @endif
            </div>
        @empty
            <p class="text-center text-sm text-gray-500">{{ __('practice.help.no_results') }}</p>
        @endforelse
    </div>
</x-filament-panels::page>
