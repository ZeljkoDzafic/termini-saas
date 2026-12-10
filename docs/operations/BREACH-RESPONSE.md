# Runbook: povreda podataka (breach notification) — NađiTermin

Port iz dental-saas (`docs/operations/BREACH-RESPONSE.md`), prilagođen uslužnim djelatnostima.

> **Ovo je preporuka za pregled čovjeka i operativni nacrt, ne pravni savjet ni konačan
> zaključak.** Rokovi i obaveze prijave zavise od pravnog statusa (kontrolor/obrađivač),
> jurisdikcije klijenata i ugovora; moraju ih potvrditi pravni savjetnik i DPO prije nego se
> runbook smatra važećim. Mjesta označena **[POTVRDITI]** su namjerno otvorena.

Povezani dokumenti: `docs/operations/DEPLOYMENT.md`, `docs/operations/PRODUCTION.md`, `AGENTS.md`. Dokumenti
`docs/security/*`, `docs/legal/*` i `BACKUP-RESTORE.md` (DPA, politika privatnosti, DPIA) iz dental-saas NISU preneseni u ovaj repo;
DPA i rok obavijesti obrađivača (`[48/72]` h) tek treba ugovoriti — **[POTVRDITI]**.

## 1. Uloge (važno za rokove)

| Uloga | Ko | Šta mu je obaveza |
|---|---|---|
| Obrađivač | pružalac platforme NađiTermin (pravno lice iz `platform/config/legal.php`) | otkriti, zadržati, utvrditi obim i **obavijestiti biznis-kontrolora bez odgađanja** (DPA) |
| Kontrolor | biznis (zapisi o klijentima i terminima su njegovo vlasništvo) | odlučuje o prijavi nadzornom tijelu i o obavještavanju klijenata |
| Nadzorno tijelo | Agencija za zaštitu ličnih podataka BiH; za klijente iz EU nadležni organ države klijenta (npr. HR, SI, RS-Srbija, MK) — **[POTVRDITI]** | primalac prijave — **[POTVRDITI]** postupak, obrazac i rok za BiH i za svaku zemlju |

Okvir koji nacrti pretpostavljaju: ZZLP BiH + GDPR paralelno (kao u dokumentaciji dental-saas, `docs/legal/README.md`; nije preneseno). GDPR čl. 33
traži prijavu nadzornom tijelu od kontrolora u roku od 72 h od saznanja ako postoji rizik za prava
pojedinaca; čl. 34 obavještavanje pojedinaca pri visokom riziku. Za BiH zakon i rok provjeriti
sa advokatom. Ako biznis u zapisima drži podatke koji spadaju u posebne kategorije, "rizik" se ne smije olako procjenjivati kao nizak.

Tim za incident (popuniti prije produkcije): **[POTVRDITI]** incident lead, tehnički lead, DPO,
pravni kontakt, kontakt komunikacija. Bez ovih imena runbook se ne može izvršiti u roku.

## 2. Šta je povreda

Svaki događaj koji dovodi do slučajnog ili nezakonitog uništenja, gubitka, izmjene, neovlaštenog
otkrivanja ili pristupa ličnim podacima. Primjeri za ovu platformu:

- tenant A vidi ili mijenja podatke tenanta B (RLS/policy propust; Ustav §3);
- procurio API token klijenta ili osoblja, izgubljen/ukraden uređaj sa prijavom;
- neovlašten pristup bazi, storageu (S3/MinIO), backupu, `.env` ili Coolify tajnama;
- signed URL dokumenta ili izvoz podataka poslan pogrešnoj osobi;
- zloupotreba break-glass pristupa ili pristup bez consent granta;
- ransomware / gubitak podataka bez mogućnosti oporavka;
- slanje poruke (SMS/e-mail/Viber/Telegram) pogrešnom primaocu sa osjetljivim kontekstom;
- procurila osjetljive napomene ili token u aplikacionom logu (AGENTS.md pravilo 7).

Sumnja je dovoljna da se pokrene proces; kasnije se može zatvoriti kao "nije povreda".

## 3. Vremenska linija

Sat počinje u trenutku **saznanja** (kad je neko iz tima razumno siguran da je došlo do povrede),
ne kad je istraga završena. Bilježiti tačno vrijeme u dnevnik incidenta.

| Rok | Aktivnost |
|---|---|
| T+0 | Otvoriti dnevnik incidenta (vremenska linija, ko je šta uradio, **bez** ličnih podataka klijenata u tekstu). Imenovati incident lead-a. |
| T+1 h | Zadržavanje (sekcija 4). Sačuvati dokaze prije bilo kakvog čišćenja. |
| T+4 h | Prva procjena obima: koji tenanti, koje kategorije podataka, koliko klijenata, da li osjetljivi podaci (sekcija 5). |
| T+24 h | Preliminarna obavijest biznisima-kontrolorima ako je njihov podatak pogođen ili se ne može isključiti. Ne čekati potpunu istragu. |
| ≤ rok iz DPA **[48/72 h — POTVRDITI]** | Konačna formalna obavijest kontroloru sa sadržajem iz sekcije 6. |
| ≤ 72 h od saznanja kontrolora | Kontrolor odlučuje o prijavi nadzornom tijelu (GDPR čl. 33). Platforma mu daje podatke koje ima. **[POTVRDITI]** za BiH. |
| bez odgađanja pri visokom riziku | Obavještavanje klijenata (kontrolor, uz našu pomoć; sekcija 7). |
| T+14 dana | Post-incident pregled (sekcija 8). |

## 4. Zadržavanje i dokazi

Prvo zaustaviti širenje, zatim sačuvati dokaze. Ne brisati, ne restartovati, ne "popravljati" prije
snimka stanja.

1. **Izolovati** vektor: onemogućiti kompromitovani nalog (`users`), opozvati tokene, blokirati IP
   na firewallu/proxy-ju, privremeno isključiti pogođeni endpoint (feature flag/route) umjesto
   gašenja cijele platforme, ako je moguće.
2. **Opozvati tokene**: pojedinačno `App\Domain\Identity\PatientApiTokenService::revokeAll($user)`
   (audituje se); masovno brisanje svih Sanctum tokena iz tabele `personal_access_tokens` je
   operacija sa posljedicom (odjavljuje sve uređaje, klijente i osoblje) — odobrava incident lead.
   Klijentski i staff token su odvojeni po sposobnosti (`patient`/`staff`), pa se opseg može suziti.
3. **Rotirati tajne** koje su mogle biti izložene (Coolify env: DB lozinka, S3 ključevi, API ključevi
   provajdera poruka, platni gateway, fiskalni ključevi). Rotacija `APP_KEY` poništava šifrovana
   polja i sesije — **ne rotirati bez plana** (enkripcija osjetljivih polja ovisi o ključu);
   konsultovati tehničkog lead-a.
4. **Sačuvati dokaze**: snimak (snapshot) servera/volumena, izvoz relevantnih redova iz
   `access_audit_logs` (append-only; trigger blokira UPDATE/DELETE, Ustav §4), HTTP/proxy logovi,
   Sentry događaji, Coolify deploy istorija. Čuvati na odvojenom, pristup-ograničenom mjestu.
5. Ako je pogođena baza/storage: **ne vraćati backup preko žive baze** dok se ne utvrdi obim
   (backup/restore postupak iz `DEPLOYMENT.md`; poseban dokument tek treba napisati); backup može sadržavati isti propust.
6. Ako je uzrok kod: ispraviti na posebnoj grani, test koji reprodukuje propust (za tenant izolaciju poseban test), pa hitni deploy.

## 5. Utvrđivanje obima

Izvori istine, redom pouzdanosti:

1. **`access_audit_logs`** (append-only): upit po `actor_user_id`, `acting_organization_id`,
   `patient_identity_id`, `action`, `occurred_at` za period izloženosti. Pokazuje ko je šta čitao,
   izvezao, preuzeo; broj distinktnih `patient_identity_id` po biznisu daje obim. Audit log
   ne sadrži sadržaj osjetljivih napomena ni tokene (pravilo 7), pa je siguran za dijeljenje sa kontrolorom
   u obimu njegove biznisa — **nikad ne slati zapise drugih tenanta**.
2. Tabele `consent_grants`/`practice_relationships`: da li je pristup bio opravdan.
3. Infrastrukturni logovi (proxy, DB, storage access log) za ulaz napadača.
4. `notification_log` ako je riječ o pogrešno poslatim porukama.

Za svaki pogođeni tenant zapisati: kategorije podataka (identifikacioni, kontakt, osjetljivi,
dokumenti/fotografije), približan broj klijenata, vrijeme prvog i zadnjeg pristupa, da li su
podaci bili šifrovani u mirovanju i da li je napadač mogao pročitati ključ, da li je povreda
zaustavljena, da li postoji kopija izvan našeg nadzora.

**Procjena rizika** (preporuka, odluka je na kontroloru/DPO): povreda osjetljivih podataka sa
identifikacijom ima podrazumijevano **visok** rizik; niži rizik se može obrazložiti samo ako je
dokazano da su podaci bili nečitljivi (ispravna enkripcija, ključ nije kompromitovan) ili je
primalac pouzdano uništio podatke.

## 6. Sadržaj obavijesti kontroloru (biznisu)

Slati poslije telefonskog poziva, na e-mail kontakt biznisa iz DPA. Ne slati lične podatke
klijenata e-mailom; za detalje (spisak klijenata) koristiti siguran kanal/portal.

- priroda povrede i vrijeme saznanja (i procijenjeno vrijeme nastanka);
- kategorije i približan broj pogođenih klijenata i zapisa te biznisa;
- vjerovatne posljedice;
- šta smo uradili (zadržavanje) i šta preporučujemo biznisu;
- kontakt osoba (incident lead, DPO);
- šta još nije poznato i kada slijedi novo ažuriranje. Obavijest se može slati u fazama.

## 7. Obavještavanje pojedinaca i javnosti

Odluka kontrolora (biznisa), uz našu podršku. Poruka mora biti jednostavna: šta se desilo, koji
su podaci pogođeni, kakve su moguće posljedice, šta klijent da uradi (npr. promijeniti lozinku),
kome se obratiti. Ne koristiti kanale koji sami mogu otkriti osjetljiv kontekst (SMS sa
osjetljivim sadržajem). Javne izjave i odnos sa medijima odobrava samo imenovana osoba za komunikaciju.

## 8. Post-incident

- uzrok (root cause) i zašto ga testovi/audit nisu uhvatili; novi test koji bi ga uhvatio;
- ažurirati ovaj runbook, `SECURITY-PRIVACY.md`, DPIA i registar povreda (evidencija svih
  povreda, i onih koje nisu prijavljene, sa obrazloženjem — GDPR čl. 33(5));
- pregled ugovora sa obrađivačima ako je uzrok kod njih (obavijestiti ih po njihovim ugovorima);
- rotacija ostalih tajni koje su dijelile isti put izloženosti.

## 9. Što NE raditi

- ne brisati logove ni `access_audit_logs` "radi čišćenja" (trigger to ionako blokira; ne zaobilaziti);
- ne kopirati produkcijske podatke u razvoj/staging radi reprodukcije (AGENTS.md pravilo 10);
- ne zalijepiti osjetljive napomene, token ni lične podatke u tikete, chat ili ovaj dnevnik;
- ne tvrditi javno ili biznisu "nema curenja" prije nego je obim potvrđen;
- ne odgađati obavijest zato što istraga nije gotova.

## 10. Vježba

Najmanje jednom godišnje i prije prvog produkcijskog klijenta: tabletop vježba sa scenarijem
"token osoblja procurio" i "tenant izolacija pukla". Zabilježiti vrijeme do obavijesti kontroloru i
sve rupe u kontaktima iz sekcije 1.
