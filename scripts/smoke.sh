#!/usr/bin/env bash
# Smoke test NadjiTermin nakon deploya. Samo cita (GET/HEAD), ne mijenja podatke i ne treba tajne.
# Upotreba:  scripts/smoke.sh https://nadjitermin.com
# Napomena: u produkciji aplikacija prihvata samo Host iz APP_URL (+ www), pa test ide na pravi
# domen (ne na IP ni sslip.io adresu osim ako je APP_URL postavljen na nju).
set -u
BASE="${1:-https://nadjitermin.com}"
BASE="${BASE%/}"
PASS=0; FAIL=0; WARN=0
ok()   { echo "  OK    $*"; PASS=$((PASS+1)); }
bad()  { echo "  FAIL  $*"; FAIL=$((FAIL+1)); }
warn() { echo "  WARN  $*"; WARN=$((WARN+1)); }

code() { curl -s -o /dev/null -m 20 -w '%{http_code}' "$@"; }
expect_code() { # opis url ocekivani...
  local d="$1" u="$2"; shift 2; local c; c=$(code "$u")
  for e in "$@"; do [ "$c" = "$e" ] && { ok "$d ($c)"; return; }; done
  bad "$d: dobijeno $c, ocekivano $*"
}

echo "Smoke: $BASE"
echo "[1] Health i javne stranice"
expect_code "GET /up" "$BASE/up" 200
body=$(curl -s -m 20 "$BASE/up"); echo "$body" | grep -q '"status":"ok"' && ok "/up vraca status ok" || bad "/up tijelo neocekivano"
expect_code "Naslovna" "$BASE/" 200
expect_code "Za biznise" "$BASE/za-biznise" 200
expect_code "Imenik biznisa" "$BASE/biznisi" 200
expect_code "Privatnost" "$BASE/privatnost" 200
expect_code "Uslovi" "$BASE/uslovi" 200
expect_code "Brisanje naloga" "$BASE/brisanje-naloga" 200
expect_code "API dokumentacija" "$BASE/api-docs" 200

echo "[2] Prijava (stranice moraju postojati; bez slanja podataka)"
expect_code "Filament /practice/login" "$BASE/practice/login" 200
expect_code "Filament /platform/login" "$BASE/platform/login" 200
expect_code "Klijent prijava" "$BASE/klijent/prijava" 200
expect_code "Registracija biznisa" "$BASE/registracija-biznisa" 200

echo "[3] Javni API"
expect_code "/public/practices" "$BASE/public/practices" 200
c=$(code -X POST "$BASE/staff/token" -H 'Accept: application/json'); \
  case "$c" in 401|403|405|419|422|429) ok "POST /staff/token bez podataka odbijen ($c)";; *) warn "POST /staff/token: $c (ocekivano 4xx)";; esac

echo "[4] robots / sitemap / PWA / widget"
expect_code "robots.txt" "$BASE/robots.txt" 200
curl -s -m 20 "$BASE/robots.txt" | grep -qi "sitemap:.*$(echo "$BASE" | sed 's#https\?://##')" && ok "robots.txt navodi sitemap sa ovim domenom" || warn "robots.txt Sitemap ne pokazuje na $BASE (staticka linija u public/robots.txt)"
expect_code "sitemap.xml" "$BASE/sitemap.xml" 200
curl -s -m 20 "$BASE/sitemap.xml" | grep -q "<urlset" && ok "sitemap.xml je XML urlset" || bad "sitemap.xml nije urlset"
expect_code "manifest.webmanifest" "$BASE/manifest.webmanifest" 200
curl -s -m 20 "$BASE/manifest.webmanifest" | grep -q "NađiTermin\|Na\\\\u0111iTermin" && ok "manifest nosi ime NađiTermin" || warn "manifest bez imena NađiTermin (provjeri APP_NAME)"
expect_code "sw.js" "$BASE/sw.js" 200
expect_code "widget.js" "$BASE/widget.js" 200
ct=$(curl -sI -m 20 "$BASE/widget.js" | tr -d '\r' | awk -F': ' 'tolower($1)=="content-type"{print tolower($2)}')
case "$ct" in *javascript*) ok "widget.js Content-Type javascript";; *) bad "widget.js Content-Type: ${ct:-nema}";; esac
curl -s -m 20 "$BASE/widget.js" | grep -q "data-nadjitermin" && ok "widget.js podrzava data-nadjitermin" || bad "widget.js bez data-nadjitermin"
expect_code "widget JSON za nepostojeci slug (404 je ispravno)" "$BASE/public/widget/smoke-test-ne-postoji" 404 200
expect_code "icon-192" "$BASE/icons/icon-192.png" 200

echo "[5] Filament i Vite assets (nestilizovan panel = assets nisu objavljeni)"
login=$(curl -s -m 20 "$BASE/practice/login")
for a in $(echo "$login" | grep -oE '(href|src)="[^"]+\.(css|js)[^"]*"' | sed -E 's/^(href|src)="//;s/"$//' | sort -u | head -12); do
  case "$a" in http*) u="$a";; //*) u="https:$a";; *) u="$BASE$a";; esac
  expect_code "asset $(echo "$a" | cut -c1-60)" "$u" 200
done
[ -n "$login" ] || bad "login stranica prazna"

echo "[6] HTTPS, HSTS i sigurnosna zaglavlja"
case "$BASE" in
  https://*)
    host=${BASE#https://}
    c=$(code "http://$host/up"); case "$c" in 301|302|307|308) ok "HTTP -> HTTPS redirect ($c)";; *) bad "HTTP nije preusmjeren na HTTPS ($c)";; esac;;
  *) warn "BASE nije https, preskacem redirect provjeru";;
esac
hdr=$(curl -sI -m 20 "$BASE/")
for h in "x-content-type-options: nosniff" "x-frame-options" "referrer-policy" "content-security-policy" "permissions-policy"; do
  echo "$hdr" | tr -d '\r' | grep -qi "^$h" && ok "zaglavlje $h" || bad "nedostaje zaglavlje $h"
done
echo "$hdr" | grep -qi "^strict-transport-security" && ok "HSTS prisutan" || warn "HSTS nema (ocekivano samo ako je zahtjev stigao kao https)"
echo "$hdr" | grep -qi "^x-powered-by" && warn "X-Powered-By izlozen" || ok "bez X-Powered-By"
sc=$(curl -sI -m 20 "$BASE/practice/login" | tr -d '\r' | grep -i '^set-cookie' || true)
if [ -n "$sc" ]; then echo "$sc" | grep -qi "secure" && ok "session cookie ima Secure" || bad "session cookie BEZ Secure"; echo "$sc" | grep -qi "httponly" && ok "session cookie HttpOnly" || bad "session cookie BEZ HttpOnly"; else warn "nema Set-Cookie na /practice/login"; fi

echo "[7] Ne smije biti izlozeno"
for p in /.env /horizon /telescope /storage/logs/laravel.log /.git/config; do
  c=$(code "$BASE$p"); case "$c" in 200) bad "$p vraca 200";; *) ok "$p nije javan ($c)";; esac
done

echo
echo "Rezultat: OK=$PASS FAIL=$FAIL WARN=$WARN"
[ "$FAIL" -eq 0 ]
