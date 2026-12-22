#!/bin/sh
# Vitrupe: Bootstrapin tyylitiedostosta vain käytetyt säännöt (kartoituksen kohta 12, 22.12.2026).
# Lähde vitrupe/css/bootstrap-5.3.3.min.css (alkuperäinen, ei palvelimelle ladata) →
# vitrupe/css/bootstrap-vitrupe.min.css (sivut lataavat tämän). Aja uudelleen, jos Vitrupen
# merkintään tulee uusia Bootstrap-luokkia:  npx -p purgecss@6 -p csso-cli sh scripts/vitrupe_bootstrap.sh
# Bootstrapin JS lisää osan luokista ajossa (show, collapsing, dropdown-menu-end, data-bs-popper):
# JS-nippu on mukana sisältönä, ja dynaamiset luokat on lisäksi sallittu erikseen.
set -e
cd "$(dirname "$0")/.."
mkdir -p /tmp/bvout && purgecss --config scripts/vitrupe_bootstrap.config.cjs --output /tmp/bvout/
csso /tmp/bvout/bootstrap-5.3.3.min.css --output vitrupe/css/bootstrap-vitrupe.min.css
printf '/*! Bootstrap v5.3.3 (https://getbootstrap.com/) | MIT | rajattu Vitrupen käyttämiin sääntöihin: scripts/vitrupe_bootstrap.sh */\n' | cat - vitrupe/css/bootstrap-vitrupe.min.css > /tmp/bv.css && mv /tmp/bv.css vitrupe/css/bootstrap-vitrupe.min.css
wc -c vitrupe/css/bootstrap-5.3.3.min.css vitrupe/css/bootstrap-vitrupe.min.css
