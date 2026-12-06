<x-layouts.public title="Uslovi korištenja">
    {{-- Kanonski tekst: docs/legal/USLOVI-KORISCENJA-PACIJENTI.md — stranica se azurira ISKLJUCIVO
         iz tog fajla nakon advokatske revizije (docs/legal/README.md § Proces do objave). --}}
    <section class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-14">
        <x-legal.draft-banner />

        <h1 class="mb-10 text-3xl sm:text-4xl font-bold tracking-[-0.03em] text-brand-950">Uslovi korištenja za pacijente</h1>

        <div class="space-y-8 text-stone-700 leading-relaxed text-[0.95rem]">
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">1. Šta je {{ config('app.name') }}</h2>
                <p>Javni direktorijum stomatoloških ordinacija, pretraga termina, zakazivanje i pacijentski
                portal kojim upravlja {{ config('legal.company.legal_name') }}, {{ config('legal.company.country') }}. Korištenjem prihvatate
                ove uslove.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">2. {{ config('app.name') }} nije zdravstvena ustanova</h2>
                <p>Ne pružamo zdravstvene usluge, dijagnoze ni savjete — to čini ordinacija koju izaberete.
                Provjera simptoma je informativna pomoć za usmjeravanje i <strong>nije dijagnoza</strong>.
                Kod ozbiljnih simptoma ne čekajte — kontaktirajte hitnu pomoć ili dežurnu ordinaciju;
                telefoni dežurnih ordinacija dostupni su bez prijave.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">3. Nalog i tačnost podataka</h2>
                <p>Odgovorni ste za tačnost svojih podataka i za to da pristup svom uređaju i e-pošti ne
                dijelite. Nalog za maloljetnika ili štićenika vodi zakonski zastupnik u granicama svog
                ovlaštenja.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">4. Zakazivanje i otkazivanje</h2>
                <p>Termin je zaključen tek kad ga ordinacija potvrdi (osim gdje je označeno trenutno
                potvrđivanje). Otkazivanje i nedolazak regulišu pravila ordinacije prikazana pri
                zakazivanju. {{ config('app.name') }} nije strana ugovora o liječenju između vas i ordinacije.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">5. Vaš karton i saglasnosti</h2>
                <p>Klinički karton vodi ordinacija. Kroz portal možete vidjeti svoje zapise, dati i povući
                granularnu saglasnost za dijeljenje kartona sa drugom ordinacijom, izvesti svoje podatke i
                vidjeti ko je pristupao vašim podacima. Detalji obrade su u
                <a href="{{ route('legal.privatnost') }}" class="text-brand-700 underline">Politici privatnosti</a>.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">6. Podsjetnici i komunikacija</h2>
                <p>Podsjetnike o terminima šaljemo kanalima koje omogućite (Telegram/Viber/WhatsApp uz vaš
                izričit pristanak; SMS i e-mail na kontakt koji ste dali ordinaciji). Messaging kanale
                isključujete u samoj aplikaciji (<code>/stop</code>, „Otprati") ili zahtjevom ordinaciji —
                bez uticaja na liječenje.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">7. Recenzije</h2>
                <p>Recenziju može ostaviti samo pacijent sa stvarnim iskustvom u ordinaciji. Zabranjeni su
                neistiniti navodi, govor mržnje i objavljivanje tuđih ličnih podataka. Recenzije prolaze
                moderaciju; sponzorisani sadržaj u direktorijumu je označen.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">8. Odgovornost</h2>
                <p>Ne odgovaramo za kvalitet zdravstvene usluge ordinacije, za tačnost podataka koje
                ordinacije objavljuju o sebi, ni za štetu nastalu nepoštivanjem uputa zdravstvenog radnika.
                Platforma se pruža „kakva jeste"; ne garantujemo neprekidnu dostupnost.</p>
            </div>
            <div>
                <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">9. Završne odredbe</h2>
                <p>Mjerodavno pravo Bosne i Hercegovine; za potrošače u EU primjenjuju se i prisilna
                zaštitna pravila države njihovog boravišta. Izmjene objavljujemo unaprijed. Kontakt:
                {{ config('legal.company.email') }}.</p>
            </div>
        </div>
    </section>
</x-layouts.public>
