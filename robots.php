<?php
/**
 * robots.txt (.htaccess: /robots.txt → robots.php). PHP:n kautta, jotta vastaus on aina
 * 200 ja koko sisältö: staattisena tiedostona palvelin vastasi LinkedInBotin Range-pyyntöön
 * 206 Partial Content, minkä jälkeen LinkedIn ei hakenut yhtään jakokuvaa (og:image).
 */
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: public, max-age=3600');
header('Accept-Ranges: none');
echo "User-agent: *\nAllow: /\n\nSitemap: https://manalasdungeon.lv/vitrupe/sitemap.xml\nSitemap: https://manalasdungeon.lv/sitemap.xml\n";
