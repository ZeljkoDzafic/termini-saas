@php
    use App\Http\Middleware\SetUiLocale;

    // Imena jezika su NA TOM JEZIKU (endonimi), ne prevedena — "Slovenščina", ne "Slovenački".
    // Korisnik koji traži svoj jezik u listi traži riječ koju prepoznaje; prevedena imena mu ne
    // pomažu jer ne zna na kom je jeziku trenutno stranica.
    $names = [
        'sr' => 'Srpski',
        'sr-Cyrl' => 'Српски',
        'bs' => 'Bosanski',
        'hr' => 'Hrvatski',
        'sl' => 'Slovenščina',
        'mk' => 'Македонски',
        'en' => 'English',
    ];

    // Kratka oznaka na dugmetu: za srpski se mora razlikovati pismo, inače su dvije stavke
    // vizuelno identične ("SR" i "SR").
    $short = ['sr' => 'SR', 'sr-Cyrl' => 'СР', 'bs' => 'BS', 'hr' => 'HR', 'sl' => 'SL', 'mk' => 'МК', 'en' => 'EN'];

    $current = app()->getLocale();
@endphp

{{--
    Prekidač jezika (FR-011).

    `<details>` umjesto JS dropdowna: radi bez ijedne linije skripte, ima ugrađenu tastaturnu
    navigaciju i ne pravi problem kad Livewire zamijeni dio stranice. Poznat ustupak: panel se
    zatvara ponovnim klikom na dugme ili odabirom jezika, ne i klikom bilo gdje izvan njega.
    Prihvaćeno svjesno — zatvaranje na klik izvan traži globalni event listener, a cijena mu je
    veća od koristi za kontrolu koja se otvori jednom po posjeti.
--}}
<details class="relative" {{ $attributes }}>
    <summary class="flex min-h-11 cursor-pointer list-none items-center gap-1.5 rounded-full px-2.5 text-sm font-medium text-stone-600 transition hover:bg-stone-100 hover:text-brand-950 [&::-webkit-details-marker]:hidden">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
            <circle cx="12" cy="12" r="8.6"/>
            <path d="M3.4 12h17.2" stroke-linecap="round"/>
            <path d="M12 3.4c2.2 2.4 3.4 5.4 3.4 8.6S14.2 18.2 12 20.6c-2.2-2.4-3.4-5.4-3.4-8.6S9.8 5.8 12 3.4Z"/>
        </svg>
        <span class="sr-only">{{ __('ui.locale_switch_label') }}</span>
        <span aria-hidden="true">{{ $short[$current] ?? strtoupper($current) }}</span>
        <svg class="h-3.5 w-3.5 opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m6 9 6 6 6-6"/>
        </svg>
    </summary>

    <div class="absolute right-0 z-50 mt-2 w-52 overflow-hidden rounded-2xl border border-black/[.06] bg-white/95 py-1.5 backdrop-blur-xl shadow-[0_4px_6px_-2px_rgba(29,29,74,.08),0_20px_40px_-12px_rgba(29,29,74,.25)]">
        <p class="px-3.5 pb-1.5 pt-1 text-[11px] font-semibold uppercase tracking-wider text-stone-500">{{ __('ui.locale_switch_label') }}</p>
        @foreach (SetUiLocale::selectable() as $locale)
            <form method="POST" action="{{ route('locale.store') }}">
                @csrf
                <input type="hidden" name="locale" value="{{ $locale }}">
                <button type="submit"
                        @if ($locale === $current) aria-current="true" @endif
                        class="flex min-h-10 w-full items-center justify-between px-3.5 py-2 text-sm transition hover:bg-stone-100 {{ $locale === $current ? 'font-semibold text-brand-800' : 'text-stone-600' }}">
                    <span>{{ $names[$locale] }}</span>
                    @if ($locale === $current)
                        <svg class="h-4 w-4 text-accent-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m5 12.5 4.5 4.5L19 7.5"/>
                        </svg>
                    @endif
                </button>
            </form>
        @endforeach
    </div>
</details>
