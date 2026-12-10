<x-layouts.public title="Impressum">
    {{-- Kanonski tekst: docs/legal/IMPRESSUM.md — placeholderi se popunjavaju stvarnim podacima
         pravnog subjekta prije puštanja u produkciju. --}}
    <section class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-14">
        <x-legal.draft-banner />

        <h1 class="mb-10 text-3xl sm:text-4xl font-extrabold tracking-[-0.03em] text-brand-950">Impressum</h1>

        <div class="space-y-6 text-stone-700 leading-relaxed text-[0.95rem]">
            <dl class="grid gap-3">
                <div><dt class="font-semibold text-stone-900 inline">Pružalac usluge:</dt> <dd class="inline">{{ config('legal.company.legal_name') }}</dd></div>
                <div><dt class="font-semibold text-stone-900 inline">Sjedište:</dt> <dd class="inline">{{ config('legal.company.address') }}, {{ config('legal.company.country') }}</dd></div>
                <div><dt class="font-semibold text-stone-900 inline">JIB:</dt> <dd class="inline">{{ config('legal.company.tax_id') }}</dd></div>
                <div><dt class="font-semibold text-stone-900 inline">Kontakt:</dt> <dd class="inline"><a href="mailto:{{ config('legal.company.email') }}" class="underline">{{ config('legal.company.email') }}</a>@if (config('legal.company.phone')) · {{ config('legal.company.phone') }}@endif</dd></div>
                <div><dt class="font-semibold text-stone-900 inline">Zaštita podataka:</dt> <dd class="inline"><a href="mailto:{{ config('legal.company.privacy_email') }}" class="underline">{{ config('legal.company.privacy_email') }}</a></dd></div>
            </dl>

            <p>Nadzorno tijelo za zaštitu ličnih podataka: Agencija za zaštitu ličnih podataka u BiH
            (azlp.ba).</p>

            <p>{{ config('app.name') }} je proizvod firme {{ config('legal.company.legal_name') }}</p>

            <p><strong>Napomena:</strong> {{ config('app.name') }} je tehnološka platforma i nije zdravstvena ustanova.
            Zdravstvene usluge pružaju registrovane biznise navedene u direktorijumu, svaka pod svojom
            licencom i odgovornošću.</p>
        </div>
    </section>
</x-layouts.public>
