@php($id = 'f-'.$field['code'])
<div>
    @if ($field['type'] === 'bool')
        <label class="flex items-start gap-3 text-sm text-stone-700">
            <input type="checkbox" wire:model="answers.{{ $field['code'] }}" class="mt-0.5 rounded border-stone-300 text-brand-600 focus:ring-brand-600">
            <span>{{ $field['label'] }}</span>
        </label>
    @else
        <label for="{{ $id }}" class="mb-1 block text-sm font-medium text-stone-800">{{ $field['label'] }}@if ($field['required']) <span aria-hidden="true">*</span>@endif</label>
        @if ($field['type'] === 'longtext')
            <textarea id="{{ $id }}" wire:model="answers.{{ $field['code'] }}" rows="3" @required($field['required']) class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600"></textarea>
        @elseif ($field['type'] === 'choice')
            <select id="{{ $id }}" wire:model="answers.{{ $field['code'] }}" @required($field['required']) class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
                <option value=""></option>
                @foreach ($field['options'] as $option)
                    <option value="{{ $option['code'] }}">{{ $option['label'] }}</option>
                @endforeach
            </select>
        @else
            <input id="{{ $id }}" type="text" wire:model="answers.{{ $field['code'] }}" @required($field['required']) class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5 focus:border-brand-600 focus:ring-brand-600">
        @endif
    @endif
    @error('answers.'.$field['code']) <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
</div>
