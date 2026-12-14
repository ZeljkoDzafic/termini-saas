<?php

// STROJNI PRIJEVOD: izvedeno iz srpskog (ekavica) zamjenom riječi; nije jezički ni pravno pregledano [ČEKA PRAVNI PREGLED].

return [
    'banner_title' => 'Nacrt dokumenta, nije pravno pregledan',
    'banner_text' => 'Ovaj tekst je radna verzija i ne smije se smatrati konačnim pravnim dokumentom. Dijelovi označeni sa :pending čekaju advokata.',
    'nav_label' => 'Pravne informacije',
    'nav' => [
        'terms' => 'Uslovi korištenja',
        'privacy' => 'Politika privatnosti',
        'cookies' => 'Politika kolačića',
        'dpa' => 'Obrada podataka',
        'imprint' => 'Pravne informacije',
        'request' => 'Zahtjev za podatke',
    ],
    'footer_label' => 'Pravno',
    'languages' => 'Jezici',
    'version_line' => 'Verzija dokumenta: :version (nacrt). Ažurirano: :date.',
    'register_accept' => 'Prihvatam :terms i potvrđujem da sam pročitao/la :privacy.',
    'register_accept_terms' => 'uslove korištenja',
    'register_accept_privacy' => 'politiku privatnosti',
    'register_required' => 'Za nastavak je potrebno prihvatiti uslove korištenja i politiku privatnosti.',
    'register_version' => 'Verzija dokumenata: :version.',
    'admin_warning' => 'Pravni tekstovi su nacrt i nisu pravno pregledani (LEGAL_REVIEWED=false). Ne objavljivati proizvod javno dok advokat ne odobri tekstove.',
    'processors' => [
        'head' => ['Naziv', 'Svrha', 'Kategorije podataka', 'Lokacija obrade', 'Uloga'],
        'type_processor' => 'Podobrađivač',
        'type_authority' => 'Primalac po zakonu (organ vlasti)',
        'none' => 'Nema uključenih dodatnih servisa.',
        'note' => 'Spisak se generiše iz servisa koji su u ovoj instalaciji stvarno uključeni i podešeni; isključeni kanali i provajderi se ne navode. Lokacije obrade su pretpostavke koje se potvrđuju prije objave i prilažu se uz ugovor o obradi :pending',
    ],
    'cookies' => [
        'head' => ['Naziv', 'Svrha', 'Trajanje', 'Vrsta'],
        'session' => [
            'purpose' => 'Prijava i sigurnost sesije; pamti i izabrani jezik prikaza.',
            'type' => 'Neophodan (sesija)',
        ],
        'xsrf' => [
            'purpose' => 'Zaštita obrazaca od lažnih zahtjeva (CSRF).',
            'type' => 'Neophodan (sigurnost)',
        ],
        'locale' => [
            'purpose' => 'Izabrani jezik prikaza (čuva se u sesiji, ne kao poseban kolačić).',
            'type' => 'Funkcionalan (sesija)',
        ],
    ],
    'company' => [
        'legal_name' => 'Pravno lice',
        'name' => 'Naziv proizvoda',
        'address' => 'Sedište',
        'country' => 'Država',
        'tax_id' => 'JIB',
        'email' => 'E-pošta',
        'phone' => 'Telefon',
        'privacy_email' => 'Kontakt za zaštitu podataka i zahtjeve',
    ],
    'request' => [
        'kind' => 'Vrsta zahtjeva',
        'kinds' => [
            'access' => 'Pristup mojim podacima',
            'rectification' => 'Ispravka podataka',
            'erasure' => 'Brisanje podataka',
            'objection' => 'Prigovor na obradu',
            'other' => 'Drugo',
        ],
        'name' => 'Ime i prezime',
        'contact' => 'E-pošta za odgovor',
        'details' => 'Opis zahtjeva (bez zdravstvenih podataka i bez lozinki)',
        'submit' => 'Pošalji zahtjev',
        'sent' => 'Zahtjev je poslat. Odgovor stiže na navedenu e-adresu.',
        'no_email' => 'Kontakt adresa za zahtjeve još nije podešena (LEGAL_PRIVACY_EMAIL). Do tada se obratite licu navedenom na stranici Pravne informacije :pending',
    ],
    'inventory' => [
        'head' => ['Kategorija podataka', 'Svrha', 'Pravni osnov', 'Rok čuvanja'],
        'rows' => [
            [
                'Nalog klijenta: ime, e-pošta, telefon, lozinka (heš)',
                'Nalog, zakazivanje, portal',
                'Izvršenje ugovora :pending',
                'Do brisanja naloga; brisanje se izvršava :grace dana nakon potvrde, do tada je moguće otkazivanje',
            ],
            [
                'Termini: usluga, vrijeme, biznis, status; poruke i napomene unesene pri zakazivanju',
                'Zakazivanje i realizacija termina',
                'Izvršenje ugovora',
                'Zapis o terminima vodi biznis; rok čuvanja prema propisima i ugovoru :pending',
            ],
            [
                'Podaci o uslugama i historiji klijenta kod biznisa (po nalogu biznisa)',
                'Evidencija biznisa',
                'Određuje biznis kao rukovalac :pending',
                'Određuje biznis; za zdravstvene ordinacije propisi o zdravstvenoj dokumentaciji :pending',
            ],
            [
                'Upitnik prije posjete: razlog dolaska, napomene; opciona pitanja o zdravlju (samo uz izričitu saglasnost sa verzijom teksta)',
                'Priprema posjete',
                'Izvršenje ugovora; za zdravstvene odgovore izričita saglasnost :pending',
                'Zdravstveni odgovori se brišu pri opozivu saglasnosti; ostalo prema pravilima biznisa :pending',
            ],
            [
                'Saglasnosti: dijeljenje podataka između biznisa, upitnik, marketing (rođendanska čestitka, podsjetnik za kontrolu), sa verzijom teksta i vrijemenom',
                'Dokaz saglasnosti i njenog opoziva',
                'Saglasnost',
                'Do opoziva; zapis o opozivu se čuva kao dokaz :pending',
            ],
            [
                'Identifikatori kanala poruka (Telegram chat ID, Viber ID, WhatsApp broj), telefon i e-pošta za podsjetnike',
                'Podsjetnici i obavještenja o terminima',
                'Saglasnost po kanalu (opt-in); SMS i e-pošta na kontakt dat biznisu :pending',
                'Do povlačenja kanala ili brisanja naloga; link za povezivanje kanala važi :optin_hours h',
            ],
            [
                'Depoziti, paketi usluga, vaučeri i transakcije: iznos, status, referenca plaćanja (nikad broj kartice)',
                'Naplata i evidencija plaćanja',
                'Izvršenje ugovora, zakonske obaveze (računovodstvo) :pending',
                'Računovodstveni rok prema propisima :pending',
            ],
            [
                'Recenzije: ocjena i tekst vezani za završen termin',
                'Javne recenzije potvrđenih posjeta',
                'Legitimni interes / saglasnost :pending',
                'Do uklanjanja (moderacija: čeka, objavljeno, odbijeno, uklonjeno)',
            ],
            [
                'Zapis pristupa podacima (audit): ko, kada, svrha; nikad anamneza ni tokeni',
                'Sigurnost i dokaz o pristupu',
                'Legitimni interes, zakonske obaveze :pending',
                'Rok nije definisan u kodu :pending',
            ],
            [
                'Nalog osoblja i vlasnika biznisa: ime, e-pošta, uloga, drugi faktor (kod e-poštom, opciono TOTP)',
                'Pristup panelu biznisa',
                'Izvršenje ugovora sa biznisom, legitimni interes (sigurnost)',
                'Trajanje ugovora; nakon toga :pending',
            ],
            [
                'Javni profil biznisa u imeniku: naziv, adresa, kontakt, radno vrijeme, usluge (biznis sam uključuje javni prikaz)',
                'Javni imenik i zakazivanje',
                'Izvršenje ugovora sa biznisom :pending',
                'Dok biznis drži profil javnim',
            ],
            [
                'Tehnički podaci (IP, uređaj) u zapisima i zaštiti od zloupotrebe',
                'Sigurnost, ograničenje broja zahtjeva',
                'Legitimni interes',
                'Rok nije definisan u kodu :pending',
            ],
        ],
    ],
    'sub' => [
        'hetzner' => [
            'name' => 'Hetzner Online GmbH',
            'purpose' => 'Hosting servera i baze podataka',
            'data' => 'Svi podaci aplikacije',
            'location' => 'Njemačka ili Finska (zavisi od regije na kojoj je postavljen sistem) [PROVJERA lokacije]',
        ],
        'cloudflare' => [
            'name' => 'Cloudflare, Inc.',
            'purpose' => 'DNS, proxy i zaštita saobraćaja',
            'data' => 'IP adresa, tehnički podaci o saobraćaju',
            'location' => 'Globalna mreža, SAD [PROVJERA lokacije]',
        ],
        'brevo' => [
            'name' => 'Brevo (Sendinblue SAS)',
            'purpose' => 'Slanje e-pošte (kodovi za prijavu, obavještenja)',
            'data' => 'E-adresa, sadržaj poruke',
            'location' => 'Francuska, EU [PROVJERA lokacije]',
        ],
        'resend' => [
            'name' => 'Resend, Inc.',
            'purpose' => 'Slanje e-pošte',
            'data' => 'E-adresa, sadržaj poruke',
            'location' => 'SAD (moguć EU region) [PROVJERA lokacije]',
        ],
        'mailjet' => [
            'name' => 'Mailjet (Sinch)',
            'purpose' => 'Slanje e-pošte',
            'data' => 'E-adresa, sadržaj poruke',
            'location' => 'Francuska, EU [PROVJERA lokacije]',
        ],
        'sendpulse' => [
            'name' => 'SendPulse',
            'purpose' => 'Slanje e-pošte',
            'data' => 'E-adresa, sadržaj poruke',
            'location' => 'Nije potvrđeno [PROVJERA lokacije]',
        ],
        'mailtrap' => [
            'name' => 'Mailtrap',
            'purpose' => 'Slanje e-pošte (produkcijski nalog)',
            'data' => 'E-adresa, sadržaj poruke',
            'location' => 'Nije potvrđeno [PROVJERA lokacije]',
        ],
        'smtp_other' => [
            'name' => 'SMTP provajder (podešen u okruženju)',
            'purpose' => 'Slanje e-pošte',
            'data' => 'E-adresa, sadržaj poruke',
            'location' => 'Zavisi od provajdera [PROVJERA lokacije]',
        ],
        'telegram' => [
            'name' => 'Telegram Messenger',
            'purpose' => 'Poruke preko Telegram bota (samo uz povezan nalog)',
            'data' => 'Telegram ID, sadržaj poruke',
            'location' => 'Više regija [PROVJERA lokacije]',
        ],
        'viber' => [
            'name' => 'Viber Media S.à r.l. (Rakuten)',
            'purpose' => 'Poruke preko Viber naloga (samo uz povezan nalog)',
            'data' => 'Viber ID, sadržaj poruke',
            'location' => 'Luksemburg, Japan [PROVJERA lokacije]',
        ],
        'whatsapp' => [
            'name' => 'Meta Platforms (WhatsApp Business)',
            'purpose' => 'Poruke preko WhatsApp-a (odobreni šabloni)',
            'data' => 'Broj telefona, sadržaj poruke',
            'location' => 'Irska, SAD [PROVJERA lokacije]',
        ],
        'infobip' => [
            'name' => 'Infobip',
            'purpose' => 'SMS poruke',
            'data' => 'Broj telefona, tekst poruke',
            'location' => 'Nije potvrđeno [PROVJERA lokacije]',
        ],
        'fcm' => [
            'name' => 'Google (Firebase Cloud Messaging)',
            'purpose' => 'Push obavještenja u mobilnoj aplikaciji osoblja',
            'data' => 'Token uređaja, tekst obavještenja',
            'location' => 'SAD, globalno [PROVJERA lokacije]',
        ],
        'anthropic' => [
            'name' => 'Anthropic, PBC',
            'purpose' => 'AI pomoć iz uputstava u panelu (model dobija samo pitanje i uputstva, bez podataka biznisa ili klijenata)',
            'data' => 'Tekst pitanja osoblja',
            'location' => 'SAD [PROVJERA lokacije]',
        ],
        'payments' => [
            'name' => 'Provajder plaćanja (podešen u okruženju)',
            'purpose' => 'Kartična plaćanja (depoziti, paketi)',
            'data' => 'Iznos, referenca naloga',
            'location' => 'Nije potvrđeno [PROVJERA lokacije]',
        ],
        'fiscal_fbi' => [
            'name' => 'Poreska uprava FBiH (fiskalizacija)',
            'purpose' => 'Prijem fiskalnih računa po zakonu',
            'data' => 'Podaci o računu (neutralni nazivi stavki)',
            'location' => 'BiH',
        ],
        'fiscal_rs' => [
            'name' => 'Poreska uprava Republike Srpske (fiskalizacija)',
            'purpose' => 'Prijem fiskalnih računa po zakonu',
            'data' => 'Podaci o računu (neutralni nazivi stavki)',
            'location' => 'BiH',
        ],
        'fiscal_serbia' => [
            'name' => 'Poreska uprava Srbije (fiskalizacija)',
            'purpose' => 'Prijem fiskalnih računa po zakonu',
            'data' => 'Podaci o računu (neutralni nazivi stavki)',
            'location' => 'Srbija',
        ],
        'fiscal_mk' => [
            'name' => 'Uprava za javne prihode Sjeverne Makedonije (fiskalizacija)',
            'purpose' => 'Prijem fiskalnih računa po zakonu',
            'data' => 'Podaci o računu (neutralni nazivi stavki)',
            'location' => 'Sjeverna Makedonija',
        ],
        'mailgun' => [
            'name' => 'Mailgun (Sinch)',
            'purpose' => 'Slanje e-pošte (potvrde, kodovi, obavještenja)',
            'data' => 'E-adresa, sadržaj poruke',
            'location' => 'EU ili SAD zavisno od podešenog endpointa [PROVJERA lokacije]',
        ],
        'sendgrid' => [
            'name' => 'SendGrid (Twilio)',
            'purpose' => 'Slanje e-pošte (potvrde, kodovi, obavještenja)',
            'data' => 'E-adresa, sadržaj poruke',
            'location' => 'SAD [PROVJERA lokacije]',
        ],
        'mailchimp' => [
            'name' => 'Mailchimp Transactional (Mandrill)',
            'purpose' => 'Slanje e-pošte (potvrde, kodovi, obavještenja)',
            'data' => 'E-adresa, sadržaj poruke',
            'location' => 'SAD [PROVJERA lokacije]',
        ],
        'monri' => [
            'name' => 'Monri',
            'purpose' => 'Kartična plaćanja depozita i paketa na stranici provajdera',
            'data' => 'Iznos, referenca plaćanja (broj kartice ne dolazi do nas)',
            'location' => 'Nije potvrđeno [PROVJERA lokacije]',
        ],
        'skrill' => [
            'name' => 'Skrill (Paysafe)',
            'purpose' => 'Plaćanja digitalnim novčanikom (rezervni provajder)',
            'data' => 'Iznos, referenca plaćanja',
            'location' => 'Nije potvrđeno [PROVJERA lokacije]',
        ],
        'sentry' => [
            'name' => 'Sentry',
            'purpose' => 'Praćenje grešaka u aplikaciji (bez IP adresa i korisničkog konteksta)',
            'data' => 'Tehnički podaci o grešci',
            'location' => 'EU ili SAD zavisno od regiona naloga [PROVJERA lokacije]',
        ],
        'google_calendar' => [
            'name' => 'Google (Calendar API)',
            'purpose' => 'Sinhronizacija kalendara biznisa koji je sam povezao nalog',
            'data' => 'Podaci o terminima koje biznis sinhronizuje',
            'location' => 'SAD, globalno [PROVJERA lokacije]',
        ],
    ],
    'pages' => [
        'terms' => [
            'title' => 'Uslovi korištenja',
            'lead' => 'Uslovi za korištenje platforme :brand (imenik biznisa, zakazivanje termina, klijentski portal i panel za biznise). Radna verzija; klauzule označene :pending piše i potvrđuje advokat.',
            'sections' => [
                [
                    'h' => '1. Šta je :brand',
                    'p' => [
                        'Javni imenik uslužnih biznisa, pretraga termina, zakazivanje i klijentski portal kojim upravlja :company. Korištenjem prihvatate ove uslove.',
                    ],
                ],
                [
                    'h' => '2. :brand nije pružalac usluga koje nalazite na platformi',
                    'p' => [
                        'Ne pružamo usluge biznisa koje nalazite na platformi, to čini biznis koji izaberete. Informacije na platformi su opšte prirode i ne predstavljaju stručni savjet. Za hitna stanja kontaktirajte nadležne službe. :brand je tehnološka platforma i nije zdravstvena ustanova.',
                    ],
                ],
                [
                    'h' => '3. Nalog i tačnost podataka',
                    'p' => [
                        'Odgovorni ste za tačnost svojih podataka i za to da pristup svom uređaju i e-pošti ne dijelite. Nalog za maloljetnika ili štićenika vodi zakonski zastupnik u granicama svog ovlašćenja. Uslovi za maloljetne korisnike i saglasnost roditelja se utvrđuju uz advokata. :pending',
                    ],
                ],
                [
                    'h' => '4. Zakazivanje i otkazivanje',
                    'p' => [
                        ':brand nije strana ugovora o usluzi između vas i biznisa. Termin je zaključen tek kad ga biznis potvrdi (osim gdje je označeno trenutno potvrđivanje). Otkazivanje i nedolazak regulišu pravila biznisa prikazana pri zakazivanju.',
                    ],
                ],
                [
                    'h' => '5. Vaši podaci i saglasnosti',
                    'p' => [
                        'Podatke o terminima i historiji vodi biznis. Kroz portal možete vidjeti svoje zapise, dati i povući saglasnost za dijeljenje podataka sa drugim biznisom, izvesti svoje podatke i vidjeti ko je pristupao vašim podacima. Detalji su u Politici privatnosti.',
                    ],
                ],
                [
                    'h' => '6. Podsjetnici i komunikacija',
                    'p' => [
                        'Podsjetnike o terminima šaljemo kanalima koje omogućite (Telegram, Viber i WhatsApp uz vaš izričit pristanak, samo ako su ti kanali uključeni; SMS i e-pošta na kontakt koji ste dali biznisu). Poruke kroz messaging kanale isključujete u samoj aplikaciji ili zahtjevom biznisu.',
                    ],
                ],
                [
                    'h' => '7. Recenzije',
                    'p' => [
                        'Recenziju može ostaviti samo klijent čiji je termin stvarno završen kod biznisa. Zabranjeni su neistiniti navodi, govor mržnje i objavljivanje tuđih ličnih podataka. Recenzije prolaze moderaciju. Pravila javnog sadržaja i postupak prijave čekaju advokata. :pending',
                    ],
                ],
                [
                    'h' => '8. Depoziti, paketi usluga i vaučeri',
                    'p' => [
                        'Depoziti, paketi i vaučeri postoje samo ako ih je biznis uključio, a online plaćanje samo ako je uključena stranica uplate i provajder plaćanja. Uslovi plaćanja, otkazivanje, povraćaj depozita, rokovi važenja, potrošačka prava (uključujući pravo na odustanak) i fiskalni računi zavise od biznisa i važećih propisa. :pending',
                    ],
                ],
                [
                    'h' => '9. Biznisi (poslovni korisnici)',
                    'p' => [
                        'Biznis je rukovalac podacima svojih klijenata i odgovoran je za zakonitost obrade, tačnost evidencije, obavještavanje klijenata, pravila otkazivanja i stručnu odgovornost; platforma je obrađivač (vidi Obrada podataka). Zdravstveni biznisi dodatno odgovaraju za zdravstvenu dokumentaciju. Cene pretplate, probni period, otkazivanje, fiskalizacija i odgovornost se uređuju ugovorom ili ponudom. :pending',
                    ],
                ],
                [
                    'h' => '10. Zabranjena upotreba',
                    'p' => [
                        'Zabranjeni su neovlašćen pristup, zaobilaženje zaštite, upis tuđih podataka bez ovlašćenja, slanje neželjenih poruka i svaka upotreba protivna propisima.',
                    ],
                ],
                [
                    'h' => '11. Odgovornost',
                    'p' => [
                        'Ne odgovaramo za kvalitet usluge biznisa, za tačnost podataka koje biznisi objavljuju o sebi, ni za štetu nastalu nepoštovanjem dogovora sa biznisom. Platforma se pruža "kakva jeste"; ne garantujemo neprekidnu dostupnost. Granice odgovornosti potvrđuje advokat. :pending',
                    ],
                ],
                [
                    'h' => '12. Završne odredbe',
                    'p' => [
                        'Mjerodavno pravo je pravo Bosne i Hercegovine; za potrošače u EU primjenjuju se i prisilna zaštitna pravila države njihovog boravišta. Nadležni sud i potrošački propisi određuju se uz advokata. Izmjene objavljujemo unapred; važeća verzija je :version. :pending',
                    ],
                ],
                [
                    'h' => '13. Kontakt',
                    'p' => ['Podaci o izdavaocu i kontakt su na stranici Pravne informacije.'],
                ],
            ],
        ],
        'privacy' => [
            'title' => 'Politika privatnosti',
            'lead' => 'Kako :brand obrađuje lične podatke klijenata, osoblja biznisa i posjetilaca. Radna verzija; klauzule označene :pending potvrđuje advokat.',
            'sections' => [
                [
                    'h' => '1. Ko smo mi',
                    'p' => [
                        ':company upravlja platformom :brand. Kontakt za zaštitu podataka: :email.',
                    ],
                ],
                [
                    'h' => '2. Dvije uloge, pročitajte ovo prvo',
                    'p' => [
                        'Za podatke javnog imenika, naloga i zakazivanja mi odlučujemo o obradi (rukovalac). Za podatke o uslugama i historiji klijenta odgovoran je biznis koji pruža uslugu: mi ih obrađujemo po nalogu biznisa i ugovoru o obradi podataka (vidi Obrada podataka), a zahtjeve o tim podacima upućujete biznisu; mi mu tehnički omogućavamo da ih izvrši. Granica uloga za portal i javni imenik čeka advokata. :pending',
                    ],
                ],
                [
                    'h' => '3. Šta obrađujemo i zašto',
                    'p' => [
                        'Tabela navodi kategorije, svrhu, pravni osnov i rok čuvanja. Osnovi i rokovi su predlog i čekaju advokata.',
                    ],
                    'block' => 'inventory',
                ],
                [
                    'h' => '4. Pravni osnov',
                    'p' => [
                        'Pravni osnov po svrsi je naveden u tabeli. Kao pretpostavku za advokata navodimo novi Zakon o zaštiti ličnih podataka BiH ("Sl. glasnik BiH" 12/25), usklađen sa GDPR-om :verify. Nije potvrđeno ni da li zamjenjuje raniji zakon :pending',
                    ],
                ],
                [
                    'h' => '5. Zdravstveni podaci i posebne kategorije',
                    'p' => [
                        'Platformu koriste i zdravstveni biznisi (npr. ordinacije). Njihovi klijenti mogu u upitniku prije posjete dobiti opciona pitanja o zdravlju; ta pitanja se prikazuju samo uz izričitu saglasnost sa verzijom teksta, a opoziv saglasnosti briše zdravstvene odgovore iz zapisa.',
                        'Za zdravstvene podatke u evidenciji biznisa rukovalac je biznis (ustanova), a platforma je obrađivač. Uslovi za posebne kategorije i uloga ustanove čekaju advokata. :pending',
                    ],
                ],
                [
                    'h' => '6. Šta NE radimo',
                    'ul' => [
                        'ne prodajemo lične podatke;',
                        'ne koristimo podatke o historiji usluga za oglašavanje;',
                        'ne treniramo AI modele na privatnim podacima klijenata;',
                        'ne čuvamo geografsku lokaciju iz pretrage.',
                    ],
                ],
                [
                    'h' => '7. Deljenje podataka između biznisa',
                    'p' => [
                        'Vaš zapis kod jednog biznisa nije automatski vidljiv drugom, samo uz vašu izričitu saglasnost koju dajete i povlačite u portalu. Svaki takav pristup se beleženi u trag pristupa koji možete pregledati.',
                    ],
                ],
                [
                    'h' => '8. Primaoci i podobrađivači',
                    'p' => [
                        'Podatke dijelimo samo sa biznisom kod kojeg koristite usluge, sa podobrađivačima nužnim za rad platforme i sa nadležnim organima kad zakon to nalaže. Lista podobrađivača se generiše iz servisa koji su u ovoj instalaciji uključeni i podešeni.',
                    ],
                    'block' => 'processors',
                ],
                [
                    'h' => '9. Prenos van BiH',
                    'p' => [
                        'Pojedini podobrađivači rade van BiH i EGP (npr. u SAD). Mehanizam prenosa i uslovi se utvrđuju uz advokata i prilažu ugovoru o obradi. :pending',
                    ],
                ],
                [
                    'h' => '10. Rokovi čuvanja',
                    'p' => [
                        'Rokovi su navedeni u tabeli iz odjeljka 3. Rokovi za evidenciju biznisa, zdravstvenu dokumentaciju i računovodstvene dokumente određuju se propisima i nisu potvrđeni u ovoj verziji. :pending',
                    ],
                ],
                [
                    'h' => '11. Vaša prava',
                    'p' => [
                        'Imate pravo na pristup, ispravku, brisanje, ograničenje obrade, prigovor, prenosivost (izvoz vlastitih podataka dostupan je u portalu) i povlačenje saglasnosti.',
                        'Brisanje naloga: stranica /brisanje-naloga šalje link za potvrdu (važi :confirm_minutes min); brisanje se izvršava nakon :grace dana, a do tada se može otkazati. Evidencija koju vodi biznis ostaje kod biznisa prema propisima :pending',
                        'Ostale zahtjeve podnesite preko stranice Zahtjev za podatke ili na :email. Interni rok odgovora je :days dana :verify. Pritužbu možete podnijeti nadležnom nadzornom organu (Agencija za zaštitu ličnih podataka u BiH; za lica u EU nadležni organ države članice) :verify.',
                    ],
                ],
                [
                    'h' => '12. Javni imenik, profili i recenzije',
                    'p' => [
                        'Javni profil biznisa nastaje tek kad ga biznis sam uključi u panelu; platforma ne objavljuje profile biznisa koji se nisu registrovali. Biznis može isključiti javni prikaz u svakom trenutku. Ako smatrate da se podatak o vama u imeniku ne bi smio nalaziti ili je netačan, pišite na :email (rok odgovora :days dana :verify) ili se obratite biznisu. :pending',
                        'Recenzije se vežu za završen termin i prolaze moderaciju. Način prikaza autora recenzije i postupak uklanjanja čekaju advokata. :pending',
                    ],
                ],
                [
                    'h' => '13. Online sastanci',
                    'p' => [
                        'Biznis može uz uslugu ponuditi link ka servisu za vidjeo sastanke (Jitsi, Zoom, Google Meet ili drugi). Sam sastanak se odvija na tom servisu po njegovim pravilima, a mi čuvamo samo link.',
                    ],
                ],
                [
                    'h' => '14. Veštačka inteligencija',
                    'p' => [
                        'AI pomoć u panelu osoblja je dostupna samo kad je podešen ključ; model dobija samo pitanje i uputstva iz dokumentacije proizvoda, bez podataka biznisa ili klijenata. Platforma ne donosi automatizovane odluke sa pravnim dejstvom.',
                    ],
                ],
                [
                    'h' => '15. Maloljetna lica',
                    'p' => [
                        'Nalog za maloljetnika vodi zakonski zastupnik. Uslovi, granica uzrasta i saglasnost roditelja čekaju advokata. :pending',
                    ],
                ],
                [
                    'h' => '16. Kolačići',
                    'p' => [
                        'Koristimo samo neophodne kolačiće, bez analitike i marketinga. Detalji su u Politici kolačića.',
                    ],
                ],
                [
                    'h' => '17. Sigurnost',
                    'p' => [
                        'Primenjene mjere uključuju izolaciju podataka po biznisu na nivou baze, zapis o pristupu osjetljivim podacima koji se ne može mijenjati ni brisati, kontrolu pristupa po ulozi i svrsi, drugi faktor za osoblje i šifrovanje osjetljivih polja. Nijedna mjera ne garantuje potpunu sigurnost.',
                    ],
                ],
                [
                    'h' => '18. Izmjene i verzija',
                    'p' => [
                        'Važeća verzija dokumenta je :version. O bitnim izmjenama obavještavamo korisnike. :pending',
                    ],
                ],
            ],
        ],
        'cookies' => [
            'title' => 'Politika kolačića',
            'lead' => ':brand koristi isključivo neophodne kolačiće, bez marketinga, bez analitike trećih strana i bez profilisanja. Zato nema banera za saglasnost.',
            'sections' => [
                [
                    'h' => '1. Šta koristimo',
                    'p' => [
                        'Tabela se generiše iz podešavanja aplikacije (naziv i trajanje sesije). Service worker aplikacije namjerno ništa ne kešira.',
                    ],
                    'block' => 'cookies',
                ],
                [
                    'h' => '2. Analitika i marketing',
                    'p' => [
                        'Ne koristimo analitičke ni marketinške kolačiće i ne ugrađujemo alate trećih strana za praćenje. Neophodni kolačići su nužni za rad usluge koju ste sami zatražili, pa je dovoljna ova informacija, bez banera. Ako se to promjeni, dodaćemo baner i evidenciju saglasnosti prije uvođenja. :pending',
                    ],
                ],
                [
                    'h' => '3. Treće strane',
                    'p' => [
                        'Stranice plaćanja i messaging aplikacije (Telegram, Viber, WhatsApp) postavljaju vlastite kolačiće na svojim domenima po svojim politikama; na to nemamo uticaja.',
                    ],
                ],
                [
                    'h' => '4. Kako upravljati',
                    'p' => [
                        'Kolačiće možete obrisati ili blokirati u pregledaču; blokiranje neophodnih onemogućava prijavu.',
                    ],
                ],
            ],
        ],
        'dpa' => [
            'title' => 'Obrada podataka (obrađivač)',
            'lead' => 'Javno obavještenje o odnosu obrade: biznis je rukovalac, :company je obrađivač. Ovo nije potpisan ugovor; potpisani ugovor o obradi (DPA) traži se na :email. Radna verzija.',
            'sections' => [
                [
                    'h' => '1. Predmet, trajanje, priroda i svrha',
                    'p' => [
                        'Platforma obrađuje podatke biznisa o klijentima (termini, kontakti, historija usluga, upitnici, saglasnosti, plaćanja depozita) radi vođenja evidencije, zakazivanja, naplate i komunikacije, u trajanju ugovora sa biznisom. :pending',
                    ],
                ],
                [
                    'h' => '2. Vrste podataka i kategorije lica',
                    'p' => [
                        'Kategorije podataka i lica su navedene u tabeli (klijenti, osoblje biznisa). Zdravstveni biznisi mogu unositi i zdravstvene podatke.',
                    ],
                    'block' => 'inventory',
                ],
                [
                    'h' => '3. Uputstva rukovaoca',
                    'p' => [
                        'Obrađivač obrađuje podatke samo po dokumentovanim uputstvima biznisa i ne koristi ih za sopstvene svrhe niti za treniranje modela.',
                    ],
                ],
                [
                    'h' => '4. Povjerljivost',
                    'p' => ['Osoblje sa pristupom je obavezno na povjerljivost. :pending'],
                ],
                [
                    'h' => '5. Mjere sigurnosti',
                    'p' => [
                        'Izolacija podataka po biznisu na nivou baze, uloge i dozvole, drugi faktor za osoblje, zapis pristupa koji se ne može mijenjati ni brisati, šifrovanje osjetljivih polja, antivirusna provjera otpremljenih dokumenata (kad je uključena), ograničenje broja zahtjeva. Potpun opis mjera čeka advokata i tehnički pregled. :pending',
                    ],
                ],
                [
                    'h' => '6. Podobrađivači',
                    'p' => [
                        'Lista ispod se generiše iz servisa koji su u ovoj instalaciji uključeni. O promjeni liste biznisi se obavještavaju i imaju pravo prigovora. :pending',
                    ],
                    'block' => 'processors',
                ],
                [
                    'h' => '7. Prenos van BiH',
                    'p' => [
                        'Uslovi i mehanizam prenosa podataka podobrađivačima van BiH i EGP određuju se uz advokata. :pending',
                    ],
                ],
                [
                    'h' => '8. Pomoć rukovaocu',
                    'p' => [
                        'Obrađivač pomaže biznisu oko zahtjeva lica na koja se podaci odnose (izvoz podataka biznisa i klijentski portal postoje), procjene uticaja i povreda podataka.',
                    ],
                ],
                [
                    'h' => '9. Povreda podataka',
                    'p' => [
                        'Obrađivač obavještava biznis o povredi podataka bez nepotrebnog odlaganja i u roku koji omogućava prijavu nadzornom organu u zakonskom roku (pretpostavka 72 h :verify). :pending',
                    ],
                ],
                [
                    'h' => '10. Revizija i inspekcija',
                    'p' => [
                        'Biznis može tražiti informacije potrebne za dokaz usklađenosti. Način revizije čeka advokata. :pending',
                    ],
                ],
                [
                    'h' => '11. Vraćanje i brisanje po prestanku',
                    'p' => [
                        'Po prestanku ugovora podaci se vraćaju ili brišu prema ugovoru; rokovi i zakonska zadržavanja čekaju advokata. :pending',
                    ],
                ],
                [
                    'h' => '12. Odgovornost i mjerodavno pravo',
                    'p' => ['Čeka advokata. :pending'],
                ],
            ],
        ],
        'imprint' => [
            'title' => 'Pravne informacije',
            'lead' => 'Podaci o izdavaocu platforme :brand. Vrednosti dolaze iz podešavanja okruženja (LEGAL_COMPANY_*); neispunjena polja su označena sa [POPUNITI].',
            'sections' => [
                [
                    'h' => 'Izdavalac',
                    'block' => 'company',
                ],
                [
                    'h' => 'Napomena',
                    'p' => [
                        ':brand je tehnološka platforma i nije zdravstvena ustanova. Zdravstvene usluge pružaju registrovani biznisi navedeni u imeniku, svaki pod svojom licencom i odgovornošću.',
                    ],
                ],
                [
                    'h' => 'Nadzorni organ za zaštitu podataka',
                    'p' => ['Agencija za zaštitu ličnih podataka u BiH :verify. :pending'],
                ],
            ],
        ],
        'request' => [
            'title' => 'Zahtjev za podatke',
            'lead' => 'Ostvarivanje prava: pristup, ispravka, brisanje, prigovor. Zahtjevi idu na kontakt za zaštitu podataka.',
            'sections' => [
                [
                    'h' => 'Brzi putevi',
                    'ul' => [
                        'Brisanje naloga: /brisanje-naloga (potvrda linkom iz e-pošte; izvršava se nakon :grace dana).',
                        'Izvoz vlastitih podataka: u klijentskom portalu.',
                        'Odjava marketinga: link za odjavu u poruci ili povlačenje saglasnosti u portalu.',
                    ],
                ],
                [
                    'h' => 'Ostali zahtjevi',
                    'p' => [
                        'Ako se vaš zahtjev odnosi na evidenciju kod biznisa, biznis je rukovalac i može vas uputiti da zahtjev podnesete njemu; mi ćemo ga proslijediti kad je to potrebno. Interni rok odgovora: :days dana :verify.',
                    ],
                    'block' => 'request_form',
                ],
            ],
        ],
    ],
];
