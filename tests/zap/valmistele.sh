#!/usr/bin/env bash
# Valmistelee sivuston kopion ZAP-skannausta varten: testikopio + testitietokanta (run.js --valmistele)
# ja .htaccess-säädöt paikalliseen osoitteeseen. Oikeaan sivustoon ei kosketa.
#   bash tests/zap/valmistele.sh /tmp/zap-sivu
set -euo pipefail
KOHDE=${1:?anna kohdekansio}
cd "$(dirname "$0")/.."                      # tests/
rm -rf "$KOHDE"
node run.js --valmistele="$KOHDE"
# HTTPS-pakotus pois (testissä ei varmennetta) ja kanoniset ohjaukset paikalliseen osoitteeseen,
# jotta ZAP pysyy testikopiossa eikä seuraa ohjausta oikealle sivustolle.
find "$KOHDE" -name .htaccess -print0 | xargs -0 sed -i \
  -e '/RewriteCond %{HTTPS} off/d' \
  -e 's#https://manalasdungeon\.lv#http://localhost:8080#g'
if grep -rq 'https://manalasdungeon\.lv' --include=.htaccess "$KOHDE"; then
  echo "Ohjaus oikeaan sivustoon jäi .htaccessiin — keskeytetään" >&2; exit 1
fi
chmod -R a+rwX "$KOHDE"                      # Apache (www-data) saa lukea ja kirjoittaa välimuistit
echo "Valmis: $KOHDE"
