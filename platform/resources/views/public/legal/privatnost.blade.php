<x-layouts.public title="Politika privatnosti">
    {{-- Kanonski tekst: docs/legal/POLITIKA-PRIVATNOSTI.md — azurira se iskljucivo iz tog fajla
         nakon advokatske revizije. --}}
    <section class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-14">
        <x-legal.draft-banner />

        <h1 class="mb-10 text-3xl sm:text-4xl font-extrabold tracking-[-0.03em] text-brand-950">Politika privatnosti</h1>

        <div class="space-y-8 text-stone-700 leading-relaxed text-[0.95rem]">
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">1. Ko smo mi</h2>
                <p>{{ config('legal.company.legal_name') }}, {{ config('legal.company.address') }}, {{ config('legal.company.country') }}, upravlja platformom {{ config('app.name') }}.
                Kontakt za zaštitu podataka: {{ config('legal.company.privacy_email') }}.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">2. Dvije uloge — pročitajte ovo prvo</h2>
                <p>Za podatke javnog imenika, naloga i zakazivanja mi odlučujemo o obradi. Za
                podatke o uslugama i historiji klijenta odgovoran je biznis koji pruža uslugu — mi ih obrađujemo po nalogu biznisa i ugovoru o obradi podataka. Zahtjeve o tim podacima upućujete biznisu; mi mu tehnički omogućavamo da ih izvrši.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">3. Šta obrađujemo i zašto</h2>
                <ul class="list-disc pl-5 space-y-1">
                    <li>identifikacione i kontakt podatke — za nalog, zakazivanje i komunikaciju;</li>
                    <li>podatke o terminima — za zakazivanje i podsjetnike;</li>
                    <li>podatke o uslugama i historiji — isključivo po nalogu biznisa;</li>
                    <li>poruke i napomene koje unesete pri zakazivanju — radi realizacije termina;</li>
                    <li>messaging identifikatore (Telegram/Viber) — samo uz vaš pristanak (opt-in);</li>
                    <li>referencu plaćanja — <strong>nikad broj kartice</strong> (plaćanje ide direktno kroz platnog provajdera);</li>
                    <li>tehničke logove — radi sigurnosti.</li>
                </ul>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">4. Šta NE radimo</h2>
                <ul class="list-disc pl-5 space-y-1">
                    <li>ne prodajemo lične podatke;</li>
                    <li>ne koristimo podatke o historiji usluga za oglašavanje;</li>
                    <li>ne treniramo AI modele na privatnim podacima klijenata;</li>
                    <li>ne pohranjujemo vašu geografsku lokaciju iz pretrage.</li>
                </ul>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">5. Dijeljenje podataka između biznisa</h2>
                <p>Vaš zapis kod jednog biznisa nije automatski vidljiv drugom — samo uz vašu izričitu
                saglasnost koju dajete i povlačite u portalu. Svaki takav pristup se bilježi u
                trag pristupa koji možete pregledati.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">6. Primaoci</h2>
                <p>Podatke dijelimo samo sa biznisom kod kojeg koristite usluge, pod-obrađivačima nužnim za rad
                platforme (hosting, e-mail, SMS/messaging i platni provajderi — uz ugovore o obradi), i
                nadležnim organima kad zakon to nalaže.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">7. Vaša prava</h2>
                <p>Pristup, ispravka, brisanje, ograničenje obrade, prigovor, izvoz vlastitih podataka (dostupan u portalu) i povlačenje
                saglasnosti. Zahtjevi: {{ config('legal.company.privacy_email') }}. Pritužba: Agencija za zaštitu ličnih podataka u BiH
                (azlp.ba); za lica u EU i nadležni organ države članice.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">8. Sigurnost</h2>
                <p>Enkripcija u prenosu i mirovanju za osjetljiva polja, izolacija podataka po biznisu
                na nivou baze, trag pristupa osjetljivim podacima koji se ne može mijenjati
                ni brisati, kontrola pristupa po ulozi i svrsi.</p>
            </div>
        </div>
    </section>
</x-layouts.public>
