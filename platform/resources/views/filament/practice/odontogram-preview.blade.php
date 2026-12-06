<div class="space-y-3">
    <a href="{{ $url }}" class="block overflow-x-auto rounded-xl transition hover:bg-gray-50 dark:hover:bg-white/5">
        <x-odontogram.teeth class="min-w-[640px]" :teeth="$teeth" />
    </a>
    <x-filament::button tag="a" :href="$url" icon="heroicon-o-pencil-square" color="gray" size="sm">{{ __('practice.odontogram.open') }}</x-filament::button>
</div>
