# T-0004 — Brisanje naloga sa grace periodom i marketinski pristanak (port iz dental-saas, PX-31/PX-32)

## Status

Predloženo (preporuka za ljudski pregled; pravni aspekti NISU potvrđeni)

## Datum

2026-12-10

## Kontekst

Dental ima trenutno brisanje pacijentskog naloga i marketinski pristanak za dvije namjene. Za uslužne djelatnosti treba i brisanje naloga
osoblja i vlasnika, javni zahtjev (Google Play i regulatorna očekivanja traže put za brisanje i izvan aplikacije), te grace period.

## Odluka

Brisanje naloga:
- `account_deletion_requests` (000080, globalna tabela). Stanja: `awaiting_confirmation` -> `scheduled` -> `completed` | `cancelled` | `blocked`.
- Javna stranica odgovara isto za svaku adresu; poruka ide kroz red poruka; zahtjev po IP-u i po hash-u adrese je ograničen.
- Potpisan, vremenski ograničen link: GET samo prikazuje, POST zaključava red i zakazuje (jednokratno; novi zahtjev poništava stari link).
- Grace period (`ACCOUNT_DELETION_GRACE_DAYS`, 14), otkazivanje linkom iz poruke, iz portala ili iz panela; `accounts:process-deletions` dnevno.
- Anonimizacija uklanja e-mail, telefon, lozinku, tokene, uređaje, sesije, kanale, saglasnosti, pristanke, bilješke o klijentu i ime/kontakt u identitetu.
  Ostaju termini, računi i uplate biznisa (poslovni zapisi; rok čuvanja nepotvrđen). Jedini vlasnik zatvara biznis i skida ga sa imenika.
- Blokade (nikad tiho otkazivanje, pravilo 9): nadolazeći termini (i klijenta i biznisa) i aktivna plaćena pretplata; provjera se ponavlja pri izvršenju.

Marketinski pristanak:
- `marketing_consents` (000081, RLS): namjene `birthday_greeting`, `recall`; verzija teksta; opoziv ne briše red; audit.
- Marketinska poruka bez važećeg pristanka se ne šalje (ni ručno iz panela). Potpisan link za odjavu opoziva sve namjene kod tog biznisa (POST).
- `organization_patient_records.marketing_opt_in` ostaje izvedena zastavica (masovna obavijest), usklađuje je servis.

## Posljedice

- Plaćamo: brisanje nije trenutno (grace period); anonimizacija ne dira poruke u prepisci niti recenzije vezane za identitet.
- Otvoreno: samostalno davanje pristanka u portalu/formi za zakazivanje (traži cross-tenant politike), tekst pristanka (advokat), rokovi čuvanja.
