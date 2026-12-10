@props(['class' => 'h-9 w-9'])

{{--
    NadjiTermin znak: indigo "app" plocica sa dva reda vremenskih slotova (zaobljene pilule); jedan
    slot je koralni = vas zakazani termin. Plocica nasljedjuje currentColor pa radi na svijetloj i
    tamnoj podlozi. Geometrija je ista kao public/icons/icon.svg (512 -> 32 jedinice).
--}}
<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 32 32" fill="none" aria-hidden="true">
    <rect width="32" height="32" rx="10" fill="currentColor"/>
    <rect x="6" y="7.5" width="20" height="6" rx="3" fill="#fff"/>
    <rect x="6" y="18.5" width="9" height="6" rx="3" fill="#fff" fill-opacity=".92"/>
    <rect x="17" y="18.5" width="9" height="6" rx="3" fill="#ff8a68"/>
</svg>
