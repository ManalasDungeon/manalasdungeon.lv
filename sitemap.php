<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/zinas.php';
/**
 * sitemap.php — sivukartta hakukoneille, osoitteessa /sitemap.xml (.htaccess).
 * Sisältää kaikki julkiset sivut kolmella kielellä hreflang-vaihtoehtoineen sekä jokaisen
 * julkaistun Ziņas-päivityksen omalla osoitteellaan. Päivittyy itsestään: uusi päivitys
 * näkyy sivukartassa heti julkaisun jälkeen, eikä tiedostoa tarvitse muokata käsin.
 * Vitrupen sivuilla on oma sivukarttansa (/vitrupe/sitemap.xml).
 */
require __DIR__ . '/db_config.php';
header('Content-Type: application/xml; charset=UTF-8');

/** Julkiset sivut: osoite (tyhjä = etusivu) ja tiedosto, jonka muokkausaika on lastmod. */
const SIVUKARTTA = [
    ''              => 'index.php',
    'cv'            => 'cv.php',
    'portfolio'     => 'portfolio.php',
    'arhitektura'   => 'arhitektura.php',
    'statuss'       => 'statuss.php',
    'api'           => 'api.php',
    'blogi'         => 'blogi.php',
    'celojums'      => 'celojums.php',
    'vidzeme'       => 'vidzeme.php',
    'karte'         => 'karte.php',
    'hronika'       => 'hronika.php',
    'joga'          => 'joga.php',
    'pranajama'     => 'pranajama.php',
    'viesu_gramata' => 'viesu_gramata.php',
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

// Tietokannan katko ei saa kaataa sivukarttaa (hakukone saisi 500-virheen): sivut ja case-tarinat tulevat silti
try {
    $zinat = db()->query(
        "SELECT id, virsraksts, izveidots FROM zinas
         WHERE publicets = 1 AND kategorija = 'zina' ORDER BY izveidots DESC, id DESC"
    )->fetchAll();
} catch (Throwable $e) {
    error_log('sitemap: ' . $e->getMessage());
    $zinat = [];
}
$uusinZina = $zinat ? substr($zinat[0]['izveidots'], 0, 10) : null;

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">', "\n";

foreach (SIVUKARTTA as $polku => $tiedosto) {
    $lastmod = date('Y-m-d', @filemtime(__DIR__ . '/' . $tiedosto) ?: time());
    if ($polku === 'blogi' && $uusinZina !== null && $uusinZina > $lastmod) $lastmod = $uusinZina;
    echo sivukartta_rivit(static fn(string $lg): string => page_url($polku, $lg), $lastmod, $x);
}
require_once __DIR__ . '/includes/tapaukset.php';
$tpMod = date('Y-m-d', @filemtime(__DIR__ . '/includes/tapaukset.php') ?: time());
foreach (tapaus_slugit() as $tp) {                       // portfolion case-tarinat
    echo sivukartta_rivit(static fn(string $lg): string => tapaus_url($tp, $lg), $tpMod, $x);
}
foreach ($zinat as $z) {
    echo sivukartta_rivit(static fn(string $lg): string => zina_url($z, $lg), substr($z['izveidots'], 0, 10), $x);
}
echo "</urlset>\n";
