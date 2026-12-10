@props(['class' => 'h-9 w-9'])

{{--
    Termini znak: indigo plocica sa "T" slozenim od dva termin-bloka i koralnom tackom (zauzet
    termin). Boja plocice nasljedjuje currentColor pa radi na svijetloj i tamnoj podlozi.
    Geometrija je ista kao public/icons/icon.svg (512 -> 32 jedinica); PNG ikone se crtaju iz nje.
--}}
<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 32 32" fill="none" aria-hidden="true">
    <rect width="32" height="32" rx="7" fill="currentColor"/>
    <rect x="7.5" y="9.25" width="17" height="4.5" rx="2.25" fill="#fff"/>
    <rect x="13.75" y="9.25" width="4.5" height="13.5" rx="2.25" fill="#fff"/>
    <circle cx="22" cy="21" r="2.25" fill="#ff8a68"/>
</svg>
