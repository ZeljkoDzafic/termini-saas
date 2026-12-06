@php
    // Pregled u panelu cita slike kroz javnu rutu samo kad je lokacija javna; inace kroz panel
    // rutu za medije (vlasnik vidi i dok je ordinacija na provjeri).
    $src = fn ($m) => $m ? route('filament.practice.media', ['media' => $m->id]) : null;
@endphp
<x-filament-panels::page>
    @if (! $loc)
        <x-filament::section>{{ __('practice.public_profile.no_location') }}</x-filament::section>
    @else
        <div class="flex flex-wrap items-center justify-between gap-3">
            @if (count($locations) > 1)
                <select wire:model.live="location" class="rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-white/5">
                    @foreach ($locations as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            @endif
            @if ($publicUrl)
                <x-filament::link :href="$publicUrl" target="_blank" icon="heroicon-o-arrow-top-right-on-square">{{ __('practice.public_profile.open_public') }}</x-filament::link>
            @else
                <p class="text-sm text-gray-500">{{ __('practice.public_profile.not_public_yet') }}</p>
            @endif
        </div>

        <x-filament::section :heading="__('practice.public_profile.preview')">
            <div class="overflow-hidden rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10">
                <div class="relative h-40 bg-gradient-to-br from-primary-50 to-primary-100 dark:from-white/5 dark:to-white/10">
                    @if ($cover)
                        <img src="{{ $src($cover) }}" alt="" class="h-full w-full object-cover">
                        <button type="button" wire:click="deleteMedia('{{ $cover->id }}')" wire:confirm="{{ __('practice.public_profile.delete_confirm') }}" class="absolute right-2 top-2 rounded-full bg-white/90 px-2 py-0.5 text-xs font-semibold text-gray-700">✕</button>
                    @endif
                </div>
                <div class="flex items-end gap-4 px-5 pb-5">
                    <div class="-mt-10 h-20 w-20 shrink-0 overflow-hidden rounded-2xl bg-white shadow-md ring-4 ring-white dark:bg-gray-900 dark:ring-gray-900">
                        @if ($logo)
                            <img src="{{ $src($logo) }}" alt="" class="h-full w-full object-contain">
                        @else
                            {{-- Bez logotipa: isti znak s inicijalom kao na javnom profilu i u imeniku. --}}
                            <span class="flex h-full items-center justify-center bg-gradient-to-br from-primary-500 to-primary-700 text-2xl font-semibold text-white">{{ mb_substr($loc->name, 0, 1) }}</span>
                        @endif
                    </div>
                    <div class="pt-3">
                        <p class="text-lg font-bold tracking-tight text-gray-950 dark:text-white">{{ $loc->name }}</p>
                        <p class="text-sm text-gray-500">{{ $loc->city }}</p>
                    </div>
                </div>
                <p class="whitespace-pre-line px-5 pb-5 text-sm text-gray-700 dark:text-gray-300">{{ $loc->description ?: __('practice.public_profile.no_description') }}</p>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('practice.public_profile.gallery')" :description="__('practice.public_profile.gallery_hint', ['max' => \App\Domain\Directory\Media\PracticeMediaService::MAX_GALLERY])">
            @if ($gallery->isEmpty())
                <p class="text-sm text-gray-500">{{ __('practice.public_profile.no_photos') }}</p>
            @else
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                    @foreach ($gallery as $photo)
                        <div class="group relative overflow-hidden rounded-xl ring-1 ring-gray-950/5">
                            <img src="{{ $src($photo) }}" alt="" class="aspect-square w-full object-cover" loading="lazy">
                            <button type="button" wire:click="deleteMedia('{{ $photo->id }}')" wire:confirm="{{ __('practice.public_profile.delete_confirm') }}" class="absolute right-1.5 top-1.5 rounded-full bg-white/90 px-2 py-0.5 text-xs font-semibold text-gray-700">✕</button>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>

        <x-filament::section :heading="__('practice.public_profile.dentists')" :description="__('practice.public_profile.dentists_hint')">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @forelse ($providers as $p)
                    <div class="flex items-center gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 dark:ring-white/10">
                        <div class="h-14 w-14 shrink-0 overflow-hidden rounded-full bg-gray-100 dark:bg-white/5">
                            @if ($p['portrait'])<img src="{{ $src($p['portrait']) }}" alt="" class="h-full w-full object-cover">@endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold text-gray-950 dark:text-white">{{ $p['name'] }}</p>
                            {{ ($this->portraitAction)(['provider' => $p['id']])->link()->label(__($p['portrait'] ? 'practice.public_profile.change_photo' : 'practice.public_profile.add_photo')) }}
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">{{ __('practice.public_profile.no_dentists') }}</p>
                @endforelse
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('practice.public_profile.team')" :description="__('practice.public_profile.team_hint')">
            <x-slot name="afterHeader">{{ ($this->memberAction)([])->button()->size('sm') }}</x-slot>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-team-members>
                @forelse ($members as $row)
                    @php $m = $row['model']; @endphp
                    <div class="flex items-center gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 dark:ring-white/10">
                        <div class="h-14 w-14 shrink-0 overflow-hidden rounded-full bg-gray-100 dark:bg-white/5">
                            @if ($row['photo'])<img src="{{ $src($row['photo']) }}" alt="" class="h-full w-full object-cover">@endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold text-gray-950 dark:text-white">{{ $m->display_name }}@unless ($m->public) <span class="text-xs font-normal text-gray-400">· {{ __('practice.public_profile.hidden') }}</span>@endunless</p>
                            <p class="truncate text-sm text-gray-500">{{ $m->title ?: __('ui.team_role_'.$m->role) }}</p>
                            <div class="mt-1 flex gap-3 text-sm">
                                {{ ($this->memberAction)(['member' => $m->id])->link()->label(__('practice.public_profile.edit')) }}
                                <button type="button" class="text-danger-600 hover:underline" wire:click="deleteMember('{{ $m->id }}')" wire:confirm="{{ __('practice.public_profile.delete_confirm') }}">{{ __('practice.public_profile.delete') }}</button>
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">{{ __('practice.public_profile.no_members') }}</p>
                @endforelse
            </div>
        </x-filament::section>
    @endif

    <x-filament-actions::modals />
</x-filament-panels::page>
