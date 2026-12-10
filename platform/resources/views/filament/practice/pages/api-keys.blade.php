<x-filament-panels::page>
    <p class="max-w-3xl text-sm text-gray-500">
        {{ __('api_access.intro') }}
        <a href="{{ $docsUrl }}" class="font-semibold underline" target="_blank" rel="noopener">{{ __('api_access.docs') }}</a>
    </p>

    @if ($revealedSecret)
        <x-filament::section :heading="__('api_access.secret_title')" :description="__('api_access.secret_hint')">
            <code class="block break-all rounded-lg bg-gray-100 p-3 text-sm dark:bg-white/10" data-api-key-secret>{{ $revealedSecret }}</code>
            <div class="mt-3">
                <x-filament::button size="sm" color="gray" wire:click="dismissSecret">{{ __('api_access.secret_done') }}</x-filament::button>
            </div>
        </x-filament::section>
    @endif

    <x-filament::section :heading="__('api_access.nav')">
        @forelse ($keys as $key)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 py-3 last:border-0 dark:border-white/5" wire:key="key-{{ $key->id }}">
                <div>
                    <p class="font-semibold text-gray-950 dark:text-white">{{ $key->name }} <span class="font-mono text-xs text-gray-500">{{ $key->prefix }}…</span></p>
                    <p class="text-sm text-gray-500">
                        {{ implode(', ', $key->scopes) }} · {{ __('api_access.expires', ['date' => $key->expires_at->format('d.m.Y')]) }}
                        · {{ $key->last_used_at ? __('api_access.last_used', ['date' => $key->last_used_at->format('d.m.Y H:i')]) : __('api_access.never_used') }}
                        @if ($key->revoked_at) · {{ __('api_access.status_revoked') }} @elseif (! $key->isActive()) · {{ __('api_access.status_expired') }} @endif
                    </p>
                </div>
                @if ($key->isActive())
                    <div class="flex gap-2">
                        <x-filament::button size="sm" color="gray" wire:click="rotate('{{ $key->id }}')" wire:confirm="{{ __('api_access.rotate_confirm') }}">{{ __('api_access.rotate') }}</x-filament::button>
                        <x-filament::button size="sm" color="danger" wire:click="revoke('{{ $key->id }}')" wire:confirm="{{ __('api_access.revoke_confirm') }}">{{ __('api_access.revoke') }}</x-filament::button>
                    </div>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">{{ __('api_access.empty') }}</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
