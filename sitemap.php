<?php
require_once __DIR__ . '/includes/bootstrap.php';
/**
 * sitemap.php — sivukartta hakukoneille, osoitteessa /sitemap.xml (.htaccess).
 * Sisältää kaikki julkiset sivut ja case-tarinat kolmella kielellä hreflang-vaihtoehtoineen.
 * Blogi, sen päivitykset, matkablogi ja vieraskirja ovat manāsvietās.lv:n sivukartassa (siirretty 28.12.2026).
 * Vitrupen sivuilla on oma sivukarttansa (/vitrupe/sitemap.xml).
 */
header('Content-Type: application/xml; charset=UTF-8');

/** Julkiset sivut: osoite (tyhjä = etusivu) ja tiedosto, jonka muokkausaika on lastmod. */
const SIVUKARTTA = [
    ''              => 'index.php',
    'cv'            => 'cv.php',
    'portfolio'     => 'portfolio.php',
    'arhitektura'   => 'arhitektura.php',
    'statuss'       => 'statuss.php',
    'api'           => 'api.php',
    'hronika'       => 'hronika.php',
    'linkit'        => 'linkit.php',
    'privatums'     => 'privatums.php',
];

$x = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

/** Yksi <url>-merkintä jokaiselle kielelle; kaikissa samat hreflang-vaihtoehdot. */
function sivukartta_rivit(callable $url, string $lastmod, callable $x): string
{
    $alt = '';
    foreach (SITE_LANGS as $lg) {
        $alt .= '    <xhtml:link rel="alternate" hreflang="' . $lg . '" href="' . $x($url($lg)) . "\"/>\n";
    }
    $alt .= '    <xhtml:link rel="alternate" hreflang="x-default" href="' . $x($url(SITE_DEFAULT_LANG)) . "\"/>\n";
    $out = '';
    foreach (SITE_LANGS as $lg) {
        $out .= "  <url>\n    <loc>" . $x($url($lg)) . "</loc>\n" . $alt . "    <lastmod>{$lastmod}</lastmod>\n  </url>\n";
    }
    return $out;
}

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">', "\n";

foreach (SIVUKARTTA as $polku => $tiedosto) {
    $lastmod = date('Y-m-d', @filemtime(__DIR__ . '/' . $tiedosto) ?: time());
    echo sivukartta_rivit(static fn(string $lg): string => page_url($polku, $lg), $lastmod, $x);
}
require_once __DIR__ . '/includes/tapaukset.php';
$tpMod = date('Y-m-d', @filemtime(__DIR__ . '/includes/tapaukset.php') ?: time());
foreach (tapaus_slugit() as $tp) {                       // portfolion case-tarinat
    echo sivukartta_rivit(static fn(string $lg): string => tapaus_url($tp, $lg), $tpMod, $x);
}
echo "</urlset>\n";
