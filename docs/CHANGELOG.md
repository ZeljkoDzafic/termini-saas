# Changelog

## 2026-12-10 (grana nadjitermin-brand-design)

- Ime proizvoda: "Termini" postaje **NađiTermin** (nadjitermin.com) u konfiguraciji (`APP_NAME`, mail from, plaćanja, SMS/Viber sender),
  ICS (`PRODID`, `UID@nadjitermin.com`), lang paketima (7 jezika), Filament brendu, PWA manifestu, mobilnoj aplikaciji ("NađiTermin Biznis"),
  README i AGENTS. Interni identifikatori i migracije nisu dirani.
- Novi dizajn: Bricolage Grotesque (display) + DM Sans (tijelo), self-hosted; vremenski slotovi kao glavni motiv, krupne obojene
  pločice djelatnosti (9 presetova, vlastite SVG ikone), kartice biznisa sa naslovnim blokom/inicijalima, koralni "Zakaži" CTA.
- Preoblikovano: landing, imenik, profil biznisa, tok zakazivanja, samoprijava sa izborom djelatnosti (pločice), Filament paneli
  (fontovi, pilule, zaobljen kalendar).
- Novi wordmark (SVG, tekst pretvoren u staze), znak, favicon, PWA ikone (192/512/maskable/apple-touch) i OG slika 1200x630.
- A11y: skip-link, fokus, AA kontrasti pločica (vidi `docs/design/DESIGN-SYSTEM.md`).

## 2026-12-10 (grana competitive-parity-code)

- RLS: `DeployCheck::RLS_TABLES` pokriva sve tenant tabele sa RLS-om, test iz `information_schema`; migracija 000070
  daje namjerne cross-tenant rute (platform moderacija recenzija, klijentski portal) pod ne-privilegovanom ulogom.
  MRR u `SystemStatus::growth()` ide kroz `PlanCatalog::monthlyPrice`.
- Presetovi: predlošci poklon bonova (000071), terminologija klijent/pacijent u labelama kartona.
- Paketi: automatska rezervacija termina pri zakazivanju i povrat pri otkazivanju (000072).
- Depozit: javna potpisana stranica uplate iza `PAYMENTS_DEPOSIT_PAGE_ENABLED`; `RefundGateway` (fake + adapteri).
- Generičke forme i saglasnosti sa verzijom i opozivom (000073); provizije osoblja (000074).
- Staff API za mobilnu aplikaciju (potvrda, otkaz, blokade, push token) (000075); naplata pretplate iza flaga (000076).
- ADR T-0001 (pasivne faze, grupni termini, resursi za dvoje) i dokument o Reserve/Meta adapteru; bez koda u jezgru.

## 2026-12-10

- Spec 004 (`.specify/specs/004-competitive-parity/`): spec, plan i tasks za paritet sa konkurencijom.
- Spec 003 `tasks.md`: stanje poslije PR #1-#4, uklonjeni duplirani redovi.
- Novi dokumenti: `docs/design/DESIGN-SYSTEM.md`, `docs/operations/BRAND-ASSETS.md` (paleta indigo + koral),
  `docs/product/OPEN-DECISIONS.md`, `docs/CODEX_REVIEW_2026-12.md`.

## 2026-12-09 do 2026-12-10 (PR #1-#4)

- #1 P0 čišćenje, zeleni CI, `DEPLOYMENT.md`. #2 planovi, depozit, paketi i bonovi. #3 limiti rezervacija,
  QR, CRM, prepiska, sync kalendara, messaging. #4 identitet indigo + koral, sr latinica, landing.
