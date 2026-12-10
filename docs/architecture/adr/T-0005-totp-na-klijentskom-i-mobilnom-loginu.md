# T-0005 — TOTP na klijentskom i mobilnom login putu (odgođeno; WebAuthn ne)

## Status

Predloženo (preporuka za ljudski pregled, nije definitivna odluka). Dopunjuje `T-0002`.

## Datum

2026-12-10

## Kontekst

`T-0002` je uveo TOTP za osoblje (Filament). Klijentska web prijava (`PatientLogin`) i mobilni token (`PatientTokenController`)
i dalje traže jednokratni kod na e-mail kad nalog zahtijeva drugi faktor (`User::requiresLoginOtp()`); korisnik koji je sam
uključio e-mail kod ili TOTP ne može zaobići drugi faktor tim putevima. Pitanje je treba li tamo prihvatiti i TOTP.

## Odluka

Ne gradi se sada. Razlozi:

1. Upis TOTP-a (QR, potvrda, recovery kodovi) postoji samo u Filament panelu. Klijent bez naloga osoblja nema gdje da ga uključi,
   pa bi prihvatanje TOTP-a na klijentskom putu koristilo isključivo osoblju koje se istim e-mail kodom već štiti. Gradnja ekrana
   za upis u portalu i mobilnoj aplikaciji je nova površina napada bez izmjerene dobiti (isti zaključak kao dental ADR-0025).
2. Sigurnosna zamka: današnji tok `verify` prima `login_token` = ID korisnika, a drugi faktor "postoji" tek pošto je lozinka
   provjerena (kod se izdaje u koraku lozinke). TOTP kod važi stalno, pa bi `verify` sam, bez vezanog izazova, zaobišao lozinku.
3. WebAuthn/passkey: odgođeno (veći trud, zavisnost od uređaja i domena; odluka vlasnika proizvoda).

## Siguran dizajn za kasnije (ako se odluči)

- Prvi korak (lozinka) kreira vezan izazov: nasumičan jednokratan token (hash u kešu, TTL 5 min, brojač pokušaja 5) koji se vraća
  umjesto ID-a korisnika; web ga drži u sesiji (ne u Livewire svojstvu koje klijent može mijenjati).
- `verify` prihvata TOTP samo uz važeći izazov; kod se provjerava sa `pragmarx/google2fa` (prozor ±1), uz zabranu ponovne upotrebe
  istog vremenskog koraka (keš po korisniku) i zaključavanje nakon 5 grešaka (15 min), nezavisno od ograničenja rute.
- Recovery kod jednokratan i heširan (kao u panelu); audit `user.totp_login`, bez tajne i koda.
- Test: pogrešan/ponovljen kod, kod bez izazova (mora pasti), istekao izazov, isti kod dvaput, enumeracija naloga (isti odgovor).

## Posljedice

- Dobijamo: bez nove površine napada i bez ekrana za upis; zadržan postojeći e-mail kod kao drugi faktor.
- Plaćamo: osoblje sa TOTP-om na klijentskom/mobilnom putu i dalje dobija e-mail kod.
- Otvoreno: odluka vlasnika proizvoda da li klijenti uopšte treba da imaju TOTP.
