# NađiTermin: marketing i uputstva

Ovdje se drže materijali za marketing i korisnička uputstva, da budu verzionisani uz kod.

| Direktorij | Šta ide unutra |
|---|---|
| `screenshots/` | Ekrani aplikacije (PNG/WebP), imenovani `ekran-<naziv>-<sirina>-<svijetlo\|tamno>.png`. Lični podaci se nikad ne snimaju; koristiti demo korisnike. |
| `videos/sr/` | Skripte, titlovi (`.srt`), spiskovi koraka i thumbnaili za video uputstva na srpskom. |
| `videos/en/` | Isto na engleskom. |
| `videos/manifest.md` | Lista videa: naslov, jezik, trajanje, URL na servisu gdje je hostovan, ID za embed. |
| `copy/` | Tekstovi za sajt, e-mail, oglase, opisi za prodavnice aplikacija. |
| `brand/` | Logo, wordmark, ikone, boje, tipografija (izvorni SVG). |

## Pravila
- Video fajlovi (`.mp4`, `.mov`, `.webm`) se **ne** commituju u git: hostuju se na servisu za video, a ovdje se drže skripte, titlovi, thumbnaili i `manifest.md`. (`.gitignore` ih isključuje.)
- Snimati samo demo okolinu sa izmišljenim podacima.
- Nazivi proizvoda i terminologija po `DESIGN-DIRECTIONS-2026-12.md`: u tekstu "termin", ne "čas".
