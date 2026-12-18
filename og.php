<?php
/**
 * Jakokuva (Open Graph, PNG 1200 × 630):
 *   og.php?s=statuss&lang=fi   — sivun kortti (includes/jakokuva.php)
 *   og.php?zina=12&lang=lv     — ziņas-päivityksen kortti otsikosta ja päivämäärästä
 * Piirretään kerran ja tallennetaan data/og/; jos GD/FreeType puuttuu, ohjataan yleiskuvaan.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$lang = in_array($_GET['lang'] ?? '', SITE_LANGS, true) ? (string) $_GET['lang'] : SITE_DEFAULT_LANG;
$card = null;

if (isset($_GET['s'])) {
    require_once __DIR__ . '/includes/tapaukset.php';   // case_<slug>-kortit
    $card = jakokuva_sivu((string) $_GET['s'], $lang);
} elseif (isset($_GET['zina']) && ctype_digit((string) $_GET['zina']) && is_file(__DIR__ . '/db_config.php')) {
    require_once __DIR__ . '/includes/zinas.php';
    require_once __DIR__ . '/db_config.php';
    try {
        $q = db()->prepare("SELECT id, virsraksts, teksts, izveidots FROM zinas WHERE id = ? AND publicets = 1 AND kategorija = 'zina'");
        $q->execute([(int) $_GET['zina']]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $r = false;
    }
    if (is_array($r)) {
        $pv = (new DateTimeImmutable((string) $r['izveidots'], new DateTimeZone('Europe/Helsinki')))->format('d.m.Y');
        $card = ['kicker' => ['lv' => 'ZIŅAS', 'en' => 'NEWS', 'fi' => 'PÄIVITYKSET'][$lang] . ' · ' . $pv,
                 'title' => (string) $r['virsraksts'], 'sub' => zina_ote((string) $r['teksts'], $lang),
                 'tags' => [], 'accent' => '#e05561'];
    }
}

if ($card === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not found';
    exit;
}

$f = jakokuva_tiedosto($card);
if ($f === null) {
    header('Location: ' . SITE_URL . 'images/portfolio_linkedin.jpg', true, 302);
    exit;
}
$etag = '"' . basename($f, '.png') . '"';
header('Content-Type: image/png');
header('Cache-Control: public, max-age=604800');
header('ETag: ' . $etag);
header('X-Robots-Tag: noindex');
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    exit;
}
header('Content-Length: ' . filesize($f));
readfile($f);
