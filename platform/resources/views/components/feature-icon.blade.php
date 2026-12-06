@props(['name'])

{{--
    Linijske ikone za kartice na landingu.

    Ranije su tu stajali emoji (🔍 🗓️ 🩺 ⭐ 🚨 🌍). Emoji u karticama je najbrži način da
    proizvod izgleda jeftino: svaki operativni sistem ih crta drugačije (na Windowsu su
    višebojni i zdepasti, na Androidu opet drugi), ne poštuju boju brenda, ne mogu se uskladiti
    po debljini linije s ostatkom stranice, a u snimku ekrana za prezentaciju odmah odaju šablon.

    Ove su crtane ručno, 24×24, jedinstvene debljine poteza i bez ispune — nasljeđuju
    `currentColor`, pa se boje kroz `text-*` klasu kao i sve ostalo.
--}}
<svg {{ $attributes->merge(['class' => 'h-6 w-6']) }} viewBox="0 0 24 24" fill="none"
     stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"
     aria-hidden="true">
    @switch($name)
        @case('search')
            <circle cx="11" cy="11" r="7"/>
            <path d="m16.5 16.5 4 4"/>
            @break

        @case('availability')
            <rect x="3" y="5" width="18" height="16" rx="2.5"/>
            <path d="M8 3v4M16 3v4M3 10h18"/>
            <path d="m8.5 15 2.2 2.2L15.5 13"/>
            @break

        @case('verified')
            <path d="M12 3.2 19 6v5.1c0 4.2-2.8 8-7 9.3-4.2-1.3-7-5.1-7-9.3V6l7-2.8Z"/>
            <path d="m9 12 2.1 2.1L15.3 10"/>
            @break

        @case('reviews')
            <path d="m12 4 2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.6-4.8 2.6.9-5.4L4.2 9.7l5.4-.8L12 4Z"/>
            @break

        @case('emergency')
            <path d="M7 18v-4.6a5 5 0 0 1 10 0V18"/>
            <path d="M5 18h14M12 3.2v2M4.6 6.4l1.5 1.4M19.4 6.4l-1.5 1.4"/>
            @break

        @case('region')
            <circle cx="12" cy="12" r="8.6"/>
            <path d="M3.4 12h17.2"/>
            <path d="M12 3.4c2.2 2.4 3.4 5.4 3.4 8.6S14.2 18.2 12 20.6c-2.2-2.4-3.4-5.4-3.4-8.6S9.8 5.8 12 3.4Z"/>
            @break
    @endswitch
</svg>
