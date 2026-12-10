@props(['name' => 'general'])

{{--
    Vlastite linijske ikone djelatnosti (24x24, jedan potez 1.8, currentColor): ista porodica kao
    feature-icon, ali sa zaobljenijim, "igrivijim" oblicima. Kljucevi = kljucevi preseta
    (config/presets/*.php), nepoznat kljuc pada na `general`.
--}}
<svg {{ $attributes->merge(['class' => 'h-7 w-7']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('salon')
            <circle cx="6.5" cy="17.5" r="2.7"/><circle cx="6.5" cy="6.5" r="2.7"/>
            <path d="m8.6 8.4 11.4 8.9M8.6 15.6 20 6.7"/>
            @break
        @case('nails')
            <rect x="8.5" y="3" width="7" height="5" rx="1.6"/>
            <path d="M7 12.5a2.5 2.5 0 0 1 2.5-2.5h5a2.5 2.5 0 0 1 2.5 2.5v5.5a3 3 0 0 1-3 3h-4a3 3 0 0 1-3-3Z"/>
            <path d="M12 8v2M10.2 15.2c.9.9 2.7.9 3.6 0"/>
            @break
        @case('physio')
            <circle cx="12" cy="4.8" r="2.1"/>
            <path d="M12 8.6v5.4M6.5 11.2 12 9l5.5 2.2M12 14l-3.6 6.2M12 14l3.6 6.2"/>
            @break
        @case('massage_spa')
            <path d="M12 20c-4.2 0-7.5-2.4-8-6 2.3-.1 4.4.7 6 2.4.5-3 .5-6.4 2-9.4 1.5 3 1.5 6.4 2 9.4 1.6-1.7 3.7-2.5 6-2.4-.5 3.6-3.8 6-8 6Z"/>
            @break
        @case('tattoo')
            <path d="m14.5 4.5 5 5-9.6 9.6-4.4.9.9-4.400Z"/>
            <path d="m12.2 6.8 5 5M4 21h7"/>
            @break
        @case('fitness')
            <path d="M3.5 9.5v5M6.5 7v10M17.5 7v10M20.5 9.5v5M6.5 12h11"/>
            @break
        @case('pet_grooming')
            <circle cx="6.5" cy="10.5" r="1.9"/><circle cx="10" cy="6.2" r="1.9"/><circle cx="14" cy="6.2" r="1.9"/><circle cx="17.5" cy="10.5" r="1.9"/>
            <path d="M12 12.5c-3 0-5.2 2.7-4.3 5 .6 1.6 2.4 1.7 4.3 1.2 1.9.5 3.7.4 4.3-1.2.9-2.3-1.3-5-4.3-5Z"/>
            @break
        @case('tutor')
            <path d="M2.8 9 12 4.5 21.2 9 12 13.5Z"/>
            <path d="M6.5 11.2v4.300c0 1.3 2.5 2.7 5.5 2.7s5.5-1.4 5.5-2.700v-4.300M21.2 9v5"/>
            @break
        @default
            <rect x="3" y="4" width="8" height="5" rx="2.5"/><rect x="13" y="4" width="8" height="5" rx="2.5"/>
            <rect x="3" y="11" width="8" height="5" rx="2.5"/><rect x="13" y="11" width="8" height="5" rx="2.5" fill="currentColor" stroke="none"/>
            <path d="M3 19.5h18"/>
    @endswitch
</svg>
