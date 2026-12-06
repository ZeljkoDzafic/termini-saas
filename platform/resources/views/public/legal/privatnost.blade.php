<x-layouts.public title="Politika privatnosti">
    {{-- Kanonski tekst: docs/legal/POLITIKA-PRIVATNOSTI.md — azurira se iskljucivo iz tog fajla
         nakon advokatske revizije. --}}
    <section class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-14">
        <x-legal.draft-banner />

        <h1 class="mb-10 text-3xl sm:text-4xl font-bold tracking-[-0.03em] text-brand-950">Politika privatnosti</h1>

        <div class="space-y-8 text-stone-700 leading-relaxed text-[0.95rem]">
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">1. Ko smo mi</h2>
                <p>{{ config('legal.company.legal_name') }}, {{ config('legal.company.address') }}, {{ config('legal.company.country') }}, upravlja platformom {{ config('app.name') }}.
                Kontakt za zaštitu podataka: {{ config('legal.company.privacy_email') }}.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">2. Dvije uloge — pročitajte ovo prvo</h2>
                <p>Za podatke javnog direktorijuma, naloga i zakazivanja mi odlučujemo o obradi. Za
                <strong>klinički karton</strong> (nalazi, terapije, snimci) odgovorna je vaša stomatološka
                ordinacija — mi ga obrađujemo po njenom nalogu i ugovoru o obradi podataka. Zahtjeve o
                kliničkom kartonu upućujete ordinaciji; mi joj tehnički omogućavamo da ih izvrši.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">3. Šta obrađujemo i zašto</h2>
                <ul class="list-disc pl-5 space-y-1">
                    <li>identifikacione i kontakt podatke — za nalog, zakazivanje i komunikaciju;</li>
                    <li>podatke o terminima — za zakazivanje i podsjetnike;</li>
                    <li>zdravstvene podatke u kartonu — isključivo po nalogu vaše ordinacije;</li>
                    <li>odgovore u provjeri simptoma — uz vašu izričitu saglasnost, radi usmjeravanja;</li>
                    <li>messaging identifikatore (Telegram/Viber) — samo uz vaš pristanak (opt-in);</li>
                    <li>referencu plaćanja — <strong>nikad broj kartice</strong> (plaćanje ide direktno kroz platnog provajdera);</li>
                    <li>tehničke logove — radi sigurnosti.</li>
                </ul>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">4. Šta NE radimo</h2>
                <ul class="list-disc pl-5 space-y-1">
                    <li>ne prodajemo lične podatke;</li>
                    <li>ne koristimo zdravstvene podatke za oglašavanje;</li>
                    <li>ne treniramo AI modele na zdravstvenim podacima;</li>
                    <li>ne pohranjujemo vašu geografsku lokaciju iz pretrage.</li>
                </ul>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">5. Dijeljenje kartona između ordinacija</h2>
                <p>Vaš zapis kod jedne ordinacije nije automatski vidljiv drugoj — samo uz vašu izričitu,
                granularnu saglasnost koju dajete i povlačite u portalu. Svaki takav pristup se bilježi u
                revizijski trag koji možete zatražiti.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">6. Primaoci</h2>
                <p>Podatke dijelimo samo sa ordinacijom kod koje se liječite, pod-obrađivačima nužnim za rad
                platforme (hosting, e-mail, SMS/messaging i platni provajderi — uz ugovore o obradi), i
                nadležnim organima kad zakon to nalaže.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">7. Vaša prava</h2>
                <p>Pristup, ispravka, brisanje (u granicama propisa o medicinskoj dokumentaciji),
                ograničenje obrade, prigovor, izvoz vlastitih podataka (dostupan u portalu) i povlačenje
                saglasnosti. Zahtjevi: {{ config('legal.company.privacy_email') }}. Pritužba: Agencija za zaštitu ličnih podataka u BiH
                (azlp.ba); za lica u EU i nadležni organ države članice.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">8. Sigurnost</h2>
                <p>Enkripcija u prenosu i mirovanju za osjetljiva polja, izolacija podataka po ordinaciji
                na nivou baze, revizijski trag svih pristupa osjetljivim podacima koji se ne može mijenjati
                ni brisati, kontrola pristupa po ulozi i svrsi.</p>
            </div>
        </div>
    </section>
</x-layouts.public>
