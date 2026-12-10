# T-0003 — API ključevi po biznisu i javna dokumentacija iz OpenAPI (port iz dental-saas, PX-43)

## Status

Predloženo (preporuka za ljudski pregled, nije definitivna odluka)

## Datum

2026-12-10

## Kontekst

Biznisi traže da sopstveni sajt ili sistem čita lokacije i zauzetost termina. Sanctum token nije prikladan (vezan je za korisnika
i sesiju). U repou nije postojao `openapi.yaml` iako su ga dokumenti i komentari pominjali.

## Odluka

- Tabela `api_keys` (migracija 000083, RLS po biznisu): u bazi samo SHA-256 tajne i prefiks od 8 znakova; tajna se prikazuje jednom.
- Format `ntk.<organization_id>.<key_id>.<tajna>`: organizacija je u ključu da se RLS kontekst postavi prije pretrage (nije tajna; bez tačne
  tajne ne otvara ništa). Svaki neuspjeh je isti 401 (nema enumeracije), pogrešna dozvola 403, rate limit po ključu 429.
- Dozvole (`scopes`): `locations:read`, `appointments:read`; rok do 365 dana (podrazumijevano 90), rotacija sa 24 h prelaza, opoziv, audit
  (`api_key.created|rotated|revoked`, bez tajne). Izdaje samo vlasnik (`owner_admin`) u panelu ("API pristup").
- Integracioni endpointi su namjerno uski: lokacije i zauzetost bez podataka o klijentu i usluzi (pravilo 7 AGENTS.md).
- `openapi.yaml` (`.specify/specs/001-core-platform/contracts/` i servirana kopija `platform/resources/api/`), čitač `OpenApiContract` bez YAML zavisnosti,
  `/api-docs` generisana iz ugovora; `OpenApiContractTest` pada ako API ruta nije u ugovoru ili se kopije razilaze.

## Posljedice

- Plaćamo: ugovor se održava ručno (ne generiše se iz koda) i opisuje operacije i parametre, ne sve oblike odgovora.
- Dobijamo: dokumentaciju koja ne može tvrditi ono čega nema u rutama, i integracije bez dijeljenja korisničkih lozinki.
- Nema novih zavisnosti.
