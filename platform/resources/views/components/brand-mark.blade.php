@props(['class' => 'h-9 w-9'])

{{--
    Termini brand mark: calendar + check. Same file used in header/footer/icon contexts.
    Color inherits via currentColor so it works on light and dark backgrounds.
--}}
<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 32 32" fill="none" aria-hidden="true">
    <rect x="4.5" y="6.5" width="23" height="21" rx="6" fill="currentColor"/>
    <path d="M10 4.5v4M22 4.5v4M8 11.5h16" stroke="#fff" stroke-opacity=".72" stroke-width="1.8" stroke-linecap="round"/>
    <path d="m11.2 18 3.2 3.3 6.4-6.8" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
</svg>
