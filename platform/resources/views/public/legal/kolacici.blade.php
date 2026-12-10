<x-layouts.public title="Politika kolačića">
    {{-- Kanonski tekst: docs/legal/POLITIKA-KOLACICA.md. --}}
    <section class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-14">
        <x-legal.draft-banner />

        <h1 class="mb-10 text-3xl sm:text-4xl font-extrabold tracking-[-0.03em] text-brand-950">Politika kolačića</h1>

        <div class="space-y-8 text-stone-700 leading-relaxed text-[0.95rem]">
            <p>{{ config('app.name') }} koristi <strong>isključivo neophodne kolačiće</strong> — bez marketinških, bez
            analitičkih trećih strana, bez profilisanja. Zato ne prikazujemo cookie banner: neophodni
            kolačići su nužni za rad usluge koju ste sami zatražili.</p>

            <div class="overflow-x-auto">
                <table class="w-full text-sm border-collapse">
                    <thead>
                        <tr class="border-b border-stone-300 text-left text-stone-900">
                            <th class="py-2 pr-4">Kolačić</th>
                            <th class="py-2 pr-4">Svrha</th>
                            <th class="py-2">Trajanje</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-200">
                        <tr><td class="py-2 pr-4 font-mono text-xs">*_session</td><td class="py-2 pr-4">prijava i sigurnost sesije</td><td class="py-2">sesija</td></tr>
                        <tr><td class="py-2 pr-4 font-mono text-xs">XSRF-TOKEN</td><td class="py-2 pr-4">zaštita od CSRF napada</td><td class="py-2">sesija</td></tr>
                        <tr><td class="py-2 pr-4 font-mono text-xs">ui_locale</td><td class="py-2 pr-4">pamćenje izabranog jezika</td><td class="py-2">sesija</td></tr>
                    </tbody>
                </table>
            </div>

            <p>Stranice plaćanja i messaging aplikacije (Telegram/Viber/WhatsApp) postavljaju vlastite
            kolačiće na svojim domenima po svojim politikama — na to nemamo uticaja.</p>

            <p>Kolačiće možete obrisati ili blokirati u pregledaču; blokiranje neophodnih onemogućava
            prijavu.</p>
        </div>
    </section>
</x-layouts.public>
