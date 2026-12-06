# Termini SaaS — Constitution

Ovaj dokument definiše nepromjenjiva pravila. Nadjačava plan, taskove i implementacione odluke.

## 1. Spec prije koda

Svaka funkcionalnost mora imati: scenario, pravilo autorizacije, model podataka, audit događaj, acceptance test i plan migracije. Ako nešto nedostaje, prvo se dopuni specifikacija.

## 2. Tenant izolacija je nepromjenjiva

Svaki tenant-owned zapis nosi `organization_id`. Autorizacija se provjerava u policy sloju. Laravel global scope nije dovoljan sam po sebi. Test mora dokazati da tenant A ne može čitati/mijenjati podatke tenanta B.

## 3. Termin = rezervacija kapaciteta

Termin se ne potvrđuje bez provjere dostupnosti svih obaveznih resursa (osoblje, prostor/stanica, oprema gdje postoji). Sistem mora spriječiti double-booking na nivou transakcije i DB ograničenja.

## 4. Audit i trag izmjena

Kritične radnje (kreiranje/izmjena/otkazivanje termina, promjena cijene/usluge, promjena prava, izvoz podataka) moraju ostaviti audit trag: ko, kada, šta, nad kojim zapisom. Audit log je append-only.

## 5. Privatnost i minimum podataka

Prikupljati samo podatke potrebne za zakazivanje i pružanje usluge. U logove ne idu tokeni, signed URL-ovi, lozinke, potpuni kontakt podaci gdje nisu nužni. Produkcijski podaci se ne kopiraju u dev/staging.

## 6. Pouzdanost prije "pametnih" funkcija

Online booking, kalendar i dostupnost moraju biti deterministički i testirani prije AI preporuka ili automatizacija. Automatizacija ne smije potvrditi termin mimo pravila dostupnosti.

## 7. Pristupačnost i jasna komunikacija

Javni booking mora biti razumljiv na mobilnom, bez skrivenih koraka. Status termina (zahtjev/potvrđen/otkazan/završen/no-show) mora biti jasan klijentu i osoblju.

## 8. Izmjene šeme i ugovora

Migracije su izvor istine. API ugovor se mijenja zajedno sa backendom i klijentima. Breaking promjene zahtijevaju verzionisanje ili migracioni plan.
