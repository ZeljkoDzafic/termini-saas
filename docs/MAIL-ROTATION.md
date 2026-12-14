# Rotacija e-pošte (MAIL_MAILER=rotating)

> Ovo je preporuka za ljudski pregled, ne definitivan zaključak. Limiti besplatnih paketa su kao u zahtjevu vlasnika i NISU potvrđeni na stranicama provajdera (mijenjaju se); zato su isključivo konfiguracija (`config/mail_rotation.php`, env), ne tvrdnje u kodu. Datum provjere dokumentacije: 14. 12. 2026.

Namjena: transakcione poruke (kodovi za prijavu, resetovanje, podsjetnici). **Nije za masovnu poštu.** Sistem koristi JEDAN nalog po provajderu; zaobilaženje limita kroz više naloga kod istog provajdera nije implementirano i krši uslove korištenja provajdera.

## Arhitektura

```
Mail::send() -> RotatingTransport (Symfony AbstractTransport)
                  -> MailRotator
                       ProviderRegistry   (config -> ProviderConfig, uslovi: enabled, kredencijali, okruženje)
                       ProviderSelector   (priority ili weighted round-robin)
                       CircuitBreaker     (privremeno isključenje, ručno isključenje)
                       QuotaStore         (brojači dan/sat/mjesec, Cache::lock, rezerva za critical)
                       ProviderTransportFactory (Symfony EsmtpTransport; u testovima lažni)
                       StatsRecorder      (trajni agregati, tabela mail_rotation_stats)
```

Tok jedne poruke: tip poruke (header `X-Mail-Priority`: `critical|normal|bulk`, zadano `normal`; header se skida prije slanja) -> provajderi po redoslijedu -> preskoči ručno isključene i one sa otvorenim circuit breakerom -> atomski rezerviši kvotu (lock po provajderu) -> pošalji preko SMTP-a -> pri grešci vrati kvotu, zabilježi grešku i pređi na sljedećeg.

- **Kvote**: ključevi `mailrot:{provajder}:used:{day|hour|month}:{bucket}` u cache-u (Redis u produkciji, `MAIL_ROTATION_CACHE_STORE`). Bucket je u zoni `MAIL_ROTATION_TIMEZONE` (reset u ponoć / na pun sat / 1. u mjesecu), pa reset znači samo novi ključ. Rezervacija se radi pod `Cache::lock`; ako je lock zauzet duže od 3 s, provajder se tog puta preskače (nikad prekoračenje). Efektivni limit = `floor(limit * safety_margin)` (zadano 0.9, najmanje 1).
- **Tipovi poruka**: `critical` smije koristiti cijeli efektivni limit; `normal` sve osim rezerve (`MAIL_ROTATION_RESERVED_CRITICAL`, zadano 20%); `bulk` je zadano ISKLJUČEN (odbija se `DeliveryRejectedException`), a kad se uključi smije samo `MAIL_ROTATION_BULK_MAX_USAGE` (50%) efektivnog limita.
- **Circuit breaker**: greške veze/timeout/4xx/5xx otvaraju krug nakon `circuit.threshold` (3) uzastopnih grešaka na `open_seconds` (300 s); autentikacija (535/534/530) i greške tipa kvota/rate limit otvaraju odmah na sat vremena. Po isteku je provajder "polu-otvoren": jedna nova greška ga odmah ponovo isključi, uspjeh ga zatvara. Trajna odbijanja poruke (SMTP 550-554) ne diraju zdravlje provajdera i ne vrte se u krug (`DeliveryRejectedException`, bez ponovnog pokušaja).
- **Strategije**: `priority` (prvi dostupan po broju prioriteta) ili `weighted` (zajednički brojač prolazi kroz slotove težina, ostali provajderi su rezerva po prioritetu).
- **Svi iscrpljeni**: baca se `AllProvidersUnavailableException` (poruka se NE gubi) sa `retryAfterSeconds` = vrijeme do prvog resetovanja kvote ili zatvaranja kruga. Queue job je ponovo pokušava: mailable koristi trait `RetriesWhenMailUnavailable` (12 pokušaja, backoff 1 min do 12 h), a job koji šalje poštu sam koristi middleware `ReleaseWhenMailUnavailable` (release na `retryAfterSeconds`). Nakon zadnjeg pokušaja job ostaje u `failed_jobs` (`queue:retry`). Pri sinhronom slanju izuzetak stiže pozivaocu.
- **Pošiljalac po provajderu**: svaki provajder traži verifikovan domen. `from_address` je po provajderu (adresa na domeni verifikovanoj KOD TOG provajdera), envelope sender je ista adresa; Reply-To je jedinstven (`MAIL_ROTATION_REPLY_TO`, postavlja se samo ako poruka nema svoj).
- **Sandbox**: provajder `testing` (Mailtrap Sandbox) nikad nije u produkciji (`production_allowed=false`); van produkcije, kad je uključen i podešen, on je JEDINI korišteni (`MAIL_ROTATION_SANDBOX_EXCLUSIVE`), pa se nikad ne šalje prava pošta iz razvoja.
- **Opservabilnost**: log `mail_rotation.send` sadrži samo provajder, ishod, kod greške, trajanje (ms), tip poruke; nikad adrese, predmet, sadržaj ni tekst izuzetka. Upozorenja: `mail_rotation.quota_warning` (>80%, jednom po periodu), `all_providers_near_limit`, `all_providers_unavailable`. Trajni agregati u tabeli `mail_rotation_stats` (provajder, UTC sat, tip, ishod, broj, ukupno trajanje; bez adresa), čuvanje `MAIL_ROTATION_STATS_RETENTION_DAYS` (400), `StatsRecorder::prune()`.
- **Komande**: `php artisan mail:rotation:status [--json]` (iskorištenost, preostalo ovaj sat/danas/ovaj mjesec, stanje kruga), `php artisan mail:rotation:check [--provider=x]` (DNS: SPF include, DKIM selektor, DMARC; samo DNS upiti, ne šalje poštu; izlaz 1 ako nešto fali).
- **Filament stranica "Pošta"** (Platform panel, platformski administratori (`users.is_platform_admin`)): stanje i kvote po provajderu, ručno isključivanje/uključivanje, testna poruka na vlastitu adresu, upozorenja, istorija zadnjih 30 dana (tabela i SVG grafikon) iz `mail_rotation_stats`. Kredencijali su u prikazu maskirani (lozinka nikad, korisničko ime 2 znaka + zvjezdice). Stranica je generička (bez domenskih modela) i opcionalna (traži Filament 4).

## Konfiguracija po provajderu

Sve vrijednosti su env (`MAIL_<PROVAJDER>_*`, vidi `.env.example`). Provajder je u rotaciji tek kad ima `ENABLED=true`, host, korisnika, lozinku i ispravan `FROM_ADDRESS`. Izvor: službena dokumentacija, preuzeto 14. 12. 2026.; `[PROVJERA]` = nisam mogao potvrditi, provjeri u kontrolnoj tabli provajdera.

| Provajder | Host / port | Korisnik / lozinka | Limit iz zahtjeva (konfig.) | Izvor |
|---|---|---|---|---|
| Brevo | `smtp-relay.brevo.com` [PROVJERA hosta]; 587 ili 2525 (STARTTLS), 465 (SSL) | login naloga / **SMTP ključ** (ne API ključ) | 300/dan | https://developers.brevo.com/docs/smtp-integration (portovi i SMTP ključ potvrđeni; host i limit nisu) |
| Resend | `smtp.resend.com`; 465, 2465 (implicitni TLS); 25, 587, 2587 (STARTTLS) | `resend` / API ključ | 100/dan, 3.000/mj | https://resend.com/docs/send-with-smtp (potvrđeno; limiti [PROVJERA]) |
| Mailtrap Live | `live.smtp.mailtrap.io` 587 [PROVJERA] | `api` / API token [PROVJERA] | 150/dan, 4.000/mj | https://docs.mailtrap.io (stranica nije dala host; [PROVJERA]) |
| Mailjet | `in-v3.mailjet.com`; 25, 80, 587/588, 2525 (TLS opcionalno), 465 (SSL) | API ključ / tajni ključ (https://app.mailjet.com/account/relay) | 200/dan, 6.000/mj | https://dev.mailjet.com/smtp-relay/configuration/ (potvrđeno; limiti [PROVJERA]) |
| SendPulse | `smtp-pulse.com` 587 [PROVJERA] | login / SMTP lozinka [PROVJERA] | 50/sat, 400/dan, 12.000/mj | https://sendpulse.com/features/smtp (potvrđeno samo 12.000/mj i 50 e-pošte/sat na najnižem paketu; host, dnevni limit [PROVJERA]) |
| Mailtrap Sandbox (`testing`) | `sandbox.smtp.mailtrap.io` 2525 [PROVJERA] | iz inboxa sandboxa | bez zadanog limita | samo van produkcije |

SPF include i DKIM selektori NISU u kodu kao tvrdnje: ako ih znaš (kontrolna tabla provajdera pokazuje tačne zapise), postavi `MAIL_<P>_SPF_INCLUDE` i `MAIL_<P>_DKIM_SELECTORS` (zarezom odvojeno) pa ih `mail:rotation:check` provjerava; inače ispiše "unknown".

## Koraci po provajderu

1. **Nalog** (jedan, na ime firme) i potvrda e-pošte.
2. **Verifikacija domena pošiljaoca** u kontrolnoj tabli: dodaj domen (npr. `nadjitermin.com` ili poddomen `mail.nadjitermin.com`) i unesi zapise u DNS (Cloudflare): SPF (`v=spf1 include:<provajder> ... ~all`, **samo jedan** SPF zapis po domeni, include-ovi se spajaju; pazi na limit 10 DNS upita), DKIM (CNAME/TXT sa selektorom koji provajder prikaže), DMARC (`_dmarc`: `v=DMARC1; p=none; rua=mailto:...`, kasnije pooštriti). Provajderi traže da svaki domen bude verifikovan kod NJEGA; ako dijele isti domen, SPF mora sadržavati include svih, a DKIM selektori se ne sudaraju.
3. **SMTP kredencijali** (SMTP ključ / API ključ) u env produkcije (Coolify secrets), `MAIL_<P>_ENABLED=true`, `MAIL_<P>_FROM_ADDRESS`.
4. `php artisan mail:rotation:check` pa `php artisan mail:rotation:status`, zatim testna poruka sa stranice "Pošta".

## Preporučeni redoslijed i kvote

Zadani prioriteti (manji broj = ranije): Brevo 10, SendPulse 20, Mailjet 30, Mailtrap 40, Resend 50 (po dnevnom kapacitetu: 300, 400, 200, 150, 100 prije sigurnosne margine; ukupno oko 1.150/dan, 90% = oko 1.035). Mjesečni limiti su stvarno ograničenje (Mailtrap 4.000, Resend 3.000, Mailjet 6.000, SendPulse 12.000; Brevo samo dnevni), pa se uz `weighted` strategiju opterećenje može ravnomjernije rasporediti. Prilagodi nakon mjerenja isporučivosti po provajderu (stranica "Pošta" i `mail:rotation:status`). Za OTP kodove vrijedi odvojiti najpouzdaniji provajder (najmanji prioritetni broj).

## Šta kad limit prođe

- Kvota se troši po porukama; kad je provajder pri 80%, ide upozorenje, pri limitu (nakon margine) automatski se preskače.
- Kad su SVI iscrpljeni: `critical` i dalje koristi rezervu (20%), ostalo čeka. Queue ponavlja do resetovanja (sat/dan/mjesec). Ako je to često: dodaj plaćeni provajder kao zadnji u redoslijedu ili smanji slanje (npr. podsjetnike grupisati).

## Rizici

- **Promjena besplatnih limita** ili ukidanje paketa bez najave: limiti su env; provjeravaj stranice provajdera jednom kvartalno.
- **Isporučivost**: besplatni dijeljeni IP-ovi mogu imati lošiju reputaciju; više domena/provajdera dijeli reputaciju pošiljaoca (isti `From` domen kod različitih provajdera traži ispravan SPF/DKIM za svakog). Prati bounce/spam prijave u kontrolnim tablama.
- **Blokada naloga**: slanje marketinga ili velikih serija sa besplatnog paketa može dovesti do suspenzije; zato je `bulk` zadano isključen. Ne otvaraj više naloga kod istog provajdera radi većeg limita.
- **Brojanje kod provajdera** može se razlikovati od našeg (vremenske zone, odbijene poruke); zato postoji sigurnosna margina.
- **Cache nije izvor istine o računu provajdera**: gubitak Redis-a resetuje brojače (privremeno moguće prekoračenje do provajderovog 4xx, koji otvara krug). Trajni agregati su u bazi, ali ne vraćaju brojače.
- Tajne: samo env; lozinke se ne ispisuju i ne loguju (ni u izuzecima koje sistem sam baca).

## ADR: rotacija besplatnih SMTP provajdera kroz jedan Laravel transport

Status: predloženo (preporuka za ljudski pregled, ne konačna odluka). Datum: 14. 12. 2026.

- **Kontekst**: troškovi e-pošte treba da su nula dok je obim mali; besplatni paketi imaju dnevne/mjesečne/satne limite.
- **Odluka**: jedan Symfony transport `rotating` koji drži uređenu listu SMTP provajdera, kvote u cache-u pod lock-om, circuit breaker, rezervu za kritične poruke, trajne agregate u bazi. Samo Symfony SMTP (bez SDK-ova), bez novih composer paketa. Sav kod u `app/Support/MailRotation/` (+ config, migracija, Filament stranica) da se prenese skriptom `scripts/port-mail-rotation.sh`.
- **Alternative**: `failover`/`roundrobin` transporti iz Laravela (ne znaju kvote ni tipove poruka), jedan plaćeni provajder (sigurniji, ali trošak), SDK/API po provajderu (više koda, bez koristi za transakcione poruke).
- **Posljedice**: zavisnost od cache-a za brojače; više DNS zapisa (SPF/DKIM po provajderu); limiti u konfiguraciji koje treba održavati; ne zaobilazi uslove provajdera (jedan nalog po provajderu, bez masovne pošte).

## Prenos u drugi Laravel repo

Skripta `scripts/port-mail-rotation.sh /putanja/do/laravel-repoa` (živi u repou veterinar-saas, odakle je rotacija i preuzeta) kopira `app/Support/MailRotation/`, `config/mail_rotation.php`, migraciju statistike, testove, Filament stranicu i view (preskače ako drugi repo nema Filament 4) i ispisuje ručne korake: dodati `MailRotationServiceProvider` u `bootstrap/providers.php`, mailer `rotating` u `config/mail.php` (provajder ga dodaje sam ako fali), env varijable, `php artisan migrate`. Namespace `App\` se pretpostavlja; ako repo koristi drugi, zamijeni ga (`sed`). Ovisnosti: Laravel 11+ (testirano 12.77), `symfony/mailer` 7 (7.4.26), PHP 8.2+ (kod koristi `readonly class`, testirano na 8.4).

## Stanje u ovom repou (NađiTermin)

Preneseno iz veterinar-saas (skripta `port-mail-rotation.sh`), uz prilagodbe:

- Migracija `0001_01_01_000309_create_mail_rotation_stats` (numeracija ovog repoa) i isti zapis u `platform/db/schema.sql` (sekcija 15; `SchemaDriftTest` poredi migracije sa snimkom). Tabela je globalna: nema `organization_id`, primalaca ni sadržaja, zato je NAMJERNO bez RLS politike (nije u `DeployCheck::RLS_TABLES` ni `SCOPE_ONLY_TABLES`, jer ih popisuju samo tabele sa `organization_id`). Aplikaciona rola je vlasnik tabele; test pod ograničenom ulogom (NOSUPERUSER, NOBYPASSRLS) potvrđuje da upis radi bez tenant konteksta.
- Stranica "Pošta" u Platform panelu vidljiva je samo korisnicima sa `is_platform_admin` (u ovom repou nema `hasRole()`), pa varijabla `MAIL_ROTATION_PAGE_ROLE` ne postoji.
- Prioriteti poruka: `PatientOtpCodeMail`, `SignupMail`, `StaffInvitationMail` i `AccountDeletionMail` su `critical`; `AppointmentConfirmedMail` i `TableReservationMail` (potvrda, podsjetnik, lista čekanja) su `normal`. `AccountDeletionMail` je u redu čekanja: prioritet se postavlja u `build()` (zatvaranje iz konstruktora se ne može serijalizovati) i koristi `RetriesWhenMailUnavailable`. Nema `bulk` poruka. Filament-ove vlastite poruke idu kroz isti mailer sa zadanim prioritetom `normal`.
- Postojeći mailer-i (`smtp`, `brevo`, `mailgun`, `sendgrid`, `mailchimp`) ostaju netaknuti; `MAIL_MAILER=rotating` ih zamjenjuje samo kad se ručno postavi. `MAIL_BREVO_*` (rotacija, SMTP ključ) i `BREVO_API_KEY` (HTTP API mailer) su različite varijable.
- Kod je tipiziran za PHPStan `level: max` (`Cast` pomoćna klasa umjesto `(int) config(...)`), pa je analiza čista bez novih unosa u baseline.
- Testovi: `platform/tests/Feature/MailRotation/` (PHPUnit).
