#!/usr/bin/env bash
# Valmistelee sivuston kopion ZAP-skannausta varten: testikopio + testitietokanta (run.js --valmistele)
# ja .htaccess-säädöt paikalliseen osoitteeseen. Oikeaan sivustoon ei kosketa.
#   bash tests/zap/valmistele.sh /tmp/zap-sivu
set -euo pipefail
KOHDE=${1:?anna kohdekansio}
cd "$(dirname "$0")/.."                      # tests/
rm -rf "$KOHDE"
node run.js --valmistele="$KOHDE"
# Testikopio kokonaan paikalliseksi: HTTPS-pakotus pois (testissä ei varmennetta) ja sivuston
# absoluuttiset osoitteet (linkit, ohjaukset, sivukartta) muotoon http://localhost:8080, jotta ZAP
# löytää kaikki sivut eikä yksikään pyyntö mene oikealle sivustolle.
find "$KOHDE" -name .htaccess -print0 | xargs -0 sed -i -e '/RewriteCond %{HTTPS} off/d'
grep -rlIZ -E 'https?://(www\.)?manalasdungeon\.lv' "$KOHDE" | xargs -0 -r sed -i -E \
  's#https?://(www\.)?manalasdungeon\.lv#http://localhost:8080#g'
if grep -rqI -E 'https?://(www\.)?manalasdungeon\.lv' "$KOHDE"; then
  echo "Oikean sivuston osoite jäi testikopioon — keskeytetään" >&2; exit 1
fi
chmod -R a+rwX "$KOHDE"                      # Apache (www-data) saa lukea ja kirjoittaa välimuistit
echo "Valmis: $KOHDE"
