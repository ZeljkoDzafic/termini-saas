<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-5">
        <form wire:submit="send" class="dh-card space-y-5 lg:col-span-3" style="padding: 1.5rem;">
            <div>
                <label for="notice-body" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('practice.notices.body') }}</label>
                <textarea id="notice-body" wire:model.live.debounce.300ms="body" rows="4" maxlength="320"
                          placeholder="{{ __('practice.notices.placeholder') }}"
                          class="mt-1 block w-full rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"></textarea>
                <div class="mt-1 flex justify-between text-xs text-gray-500">
                    <span>{{ __('practice.notices.privacy_hint') }}</span>
                    <span class="tabular-nums">{{ mb_strlen($body) }}/320</span>
                </div>
                @error('body') <p class="mt-1 text-sm text-danger-600">{{ $message }}</p> @enderror
            </div>
            <fieldset class="space-y-2">
                <legend class="text-sm font-medium text-gray-950 dark:text-white">{{ __('practice.notices.audience') }}</legend>
                @foreach (['all', 'upcoming'] as $option)
                    <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="audience" value="{{ $option }}"> {{ __('practice.notices.audience_'.$option) }}</label>
                @endforeach
                @if ($audience === 'upcoming')
                    <div class="flex flex-wrap gap-3 pl-6">
                        <input type="date" wire:model.live="from" class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800">
                        <input type="date" wire:model.live="to" class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800">
                    </div>
                    @error('to') <p class="pl-6 text-sm text-danger-600">{{ $message }}</p> @enderror
                @endif
            </fieldset>
            <div class="flex items-center justify-between gap-4">
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('practice.notices.recipients', ['count' => $count]) }}</p>
                <x-filament::button type="submit" icon="heroicon-o-paper-airplane" :disabled="$count === 0"
                    wire:confirm="{{ __('practice.notices.confirm', ['count' => $count]) }}">{{ __('practice.notices.send') }}</x-filament::button>
            </div>
        </form>

        <div class="dh-card lg:col-span-2" style="padding: 1.5rem;">
            <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('practice.notices.history') }}</h3>
            <ul class="mt-3 divide-y divide-gray-950/5 dark:divide-white/5">
                @forelse ($history as $notice)
                    <li class="py-3 text-sm">
                        <p class="text-gray-950 dark:text-white">{{ $notice->body }}</p>
                        <p class="mt-1 text-xs text-gray-500">{{ $notice->created_at?->format('d.m.Y. H:i') }} · {{ __('practice.notices.sent_of', ['sent' => $notice->sent, 'count' => $notice->recipients]) }}</p>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-gray-500">{{ __('practice.notices.empty') }}</li>
                @endforelse
            </ul>
        </div>
    </div>
</x-filament-panels::page>
