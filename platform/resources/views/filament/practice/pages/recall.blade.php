@php
    use App\Filament\Practice\Support\PracticeLang;
    use App\Filament\Practice\Support\PracticeOptions;
    $tz = PracticeOptions::timezone();
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-4">
        <p style="color: var(--dh-label-2)" class="max-w-3xl text-sm">{{ PracticeLang::t('practice.recall.intro') }}</p>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="dh-cal-seg" style="display:inline-flex;gap:2px;padding:3px;border-radius:var(--dh-radius-sm);background:var(--dh-fill)">
                @foreach ($options as $option)
                    <button type="button" wire:click="$set('months', {{ $option }})"
                            style="padding:.3125rem .75rem;border-radius:7px;font-size:.8125rem;font-weight:{{ $months === $option ? 600 : 500 }};{{ $months === $option ? 'background:var(--dh-surface);box-shadow:0 1px 3px rgb(0 0 0 / .1);color:var(--dh-label)' : 'color:var(--dh-label-2)' }}">
                        {{ PracticeLang::choice('practice.recall.months_option', $option) }}
                    </button>
                @endforeach
            </div>
            @if ($selected !== [])
                <x-filament::button wire:click="inviteSelected" icon="heroicon-o-paper-airplane">
                    {{ PracticeLang::t('practice.recall.invite_selected', ['count' => count($selected)]) }}
                </x-filament::button>
            @endif
        </div>

        <div style="background:var(--dh-surface);border-radius:var(--dh-radius-lg);box-shadow:0 0 0 1px var(--dh-separator),var(--dh-shadow-card);overflow:hidden">
            @forelse ($rows as $row)
                <div wire:key="recall-{{ $row['patient_identity_id'] }}" class="flex items-center gap-4 px-5 py-3" style="border-top:{{ $loop->first ? '0' : '1px solid var(--dh-separator)' }}">
                    <input type="checkbox" wire:model.live="selected" value="{{ $row['last_appointment_id'] }}" class="rounded" aria-label="{{ $row['label'] }}">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold" style="color:var(--dh-label)">{{ $row['label'] }}</p>
                        <p class="text-sm" style="color:var(--dh-label-2)">
                            {{ PracticeLang::t('practice.recall.last_visit') }}: {{ $row['last_visit']->setTimezone($tz)->format('d.m.Y') }}
                            · {{ PracticeLang::choice('practice.recall.months_option', $row['months']) }}
                        </p>
                    </div>
                    @unless ($row['consented'])
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold" data-dh-tone="orange" style="background:var(--dh-tone-soft);color:var(--dh-tone-text)">{{ __('marketing.recall_no_consent') }}</span>
                    @endunless
                    @if ($row['invited_at'])
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold" data-dh-tone="green" style="background:var(--dh-tone-soft);color:var(--dh-tone-text)">
                            {{ PracticeLang::t('practice.recall.invited') }} {{ $row['invited_at']->setTimezone($tz)->format('d.m.') }}
                        </span>
                    @endif
                    <x-filament::button size="sm" color="gray" wire:click="invite('{{ $row['last_appointment_id'] }}')">
                        {{ PracticeLang::t('practice.recall.invite') }}
                    </x-filament::button>
                </div>
            @empty
                <p class="px-5 py-10 text-center text-sm" style="color:var(--dh-label-3)">{{ PracticeLang::t('practice.recall.empty') }}</p>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
