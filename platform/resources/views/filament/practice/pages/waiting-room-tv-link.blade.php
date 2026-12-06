<div class="flex flex-col gap-2">
    @if ($url)
        <input type="text" readonly value="{{ $url }}" onclick="this.select()" class="w-full rounded-lg border-0 bg-gray-100 px-3 py-2 font-mono text-xs dark:bg-white/5" />
        <a href="{{ $url }}" target="_blank" rel="noopener" class="text-sm font-semibold" style="color: var(--dh-accent)">{{ \App\Filament\Practice\Support\PracticeLang::t('practice.waiting_room.tv_screen') }} ↗</a>
    @endif
</div>
