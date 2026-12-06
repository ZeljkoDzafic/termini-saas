<x-filament-panels::page>
    <x-filament::section :heading="__('practice.team.members')">
        <div class="divide-y divide-gray-100 dark:divide-white/5" data-team-members>
            @foreach ($members as $m)
                <div class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <p class="font-semibold text-gray-950 dark:text-white">{{ $m['name'] ?? $m['email'] }}</p>
                        <p class="text-sm text-gray-500">{{ $m['name'] ? $m['email'].' · ' : '' }}{{ $m['role'] }} · {{ __('practice.team.since', ['date' => $m['since']]) }}</p>
                    </div>
                    @unless ($m['self'])
                        <x-filament::button size="sm" color="gray" wire:click="endMembership('{{ $m['id'] }}')" wire:confirm="{{ __('practice.team.remove_confirm') }}">{{ __('practice.team.remove') }}</x-filament::button>
                    @endunless
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('practice.team.invitations')" :description="__('practice.team.invitations_hint')">
        @forelse ($invitations as $i)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 py-3 last:border-0 dark:border-white/5">
                <div>
                    <p class="font-medium text-gray-950 dark:text-white">{{ $i['email'] }}</p>
                    <p class="text-sm text-gray-500">{{ $i['role'] }} · {{ __('practice.team.status_'.$i['status'], ['date' => $i['expires']]) }}</p>
                </div>
                @if ($i['status'] === 'open')
                    <x-filament::button size="sm" color="gray" wire:click="revokeInvitation('{{ $i['id'] }}')">{{ __('practice.team.revoke') }}</x-filament::button>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">{{ __('practice.team.no_invitations') }}</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
