<x-filament-panels::page>
    <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('settings_hub.intro') }}</p>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($this->cards() as $card)
            <a href="{{ $card['url'] }}" wire:key="settings-card-{{ $card['key'] }}" class="dh-card flex flex-col gap-2 p-5 transition hover:ring-2 hover:ring-primary-500">
                <div class="flex items-center gap-3">
                    <x-filament::icon :icon="$card['icon']" class="h-6 w-6 text-primary-600" />
                    <span class="text-base font-semibold text-gray-950 dark:text-white">{{ $card['title'] }}</span>
                </div>
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $card['description'] }}</p>
                <span class="mt-auto text-sm font-medium text-primary-600">{{ __('settings_hub.open') }}</span>
            </a>
        @endforeach
    </div>
</x-filament-panels::page>
