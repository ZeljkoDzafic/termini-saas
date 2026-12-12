<x-filament-panels::page>
    @if (count($this->locations()) > 1)
        <select wire:model.live="locationId" class="w-fit rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5">
            @foreach ($this->locations() as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </select>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <x-filament::button type="submit">{{ __('tables.admin.save') }}</x-filament::button>
    </form>
</x-filament-panels::page>
