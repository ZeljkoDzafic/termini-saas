@props(['cat' => 'general', 'label' => ''])

{{-- Krupna obojena plocica djelatnosti. Kao <a> ili <div> (slot) — boje po data-cat u app.css. --}}
<div data-cat="{{ $cat }}" {{ $attributes->class(['nt-tile']) }}>
    <span class="nt-tile__icon"><x-category-icon :name="$cat" class="h-6 w-6" /></span>
    <span>{{ $label !== '' ? $label : $slot }}</span>
</div>
