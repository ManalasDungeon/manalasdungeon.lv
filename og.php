<?php
/**
 * Jakokuva (Open Graph, PNG 1200 × 630):
 *   og.php?s=statuss&lang=fi   — sivun kortti (includes/jakokuva.php)
 *   og.php?zina=12&lang=lv     — ziņas-päivityksen kortti otsikosta ja päivämäärästä
 * Piirretään kerran (data/og/) ja kopioidaan /og/<nimi>-<tunniste>.png -tiedostoksi, jonka palvelin jakaa
 * jatkossa suoraan. Väärä tunniste → 404. Jos GD/FreeType puuttuu, ohjataan yleiskuvaan.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$lang = in_array($_GET['lang'] ?? '', SITE_LANGS, true) ? (string) $_GET['lang'] : SITE_DEFAULT_LANG;
$h    = isset($_GET['h']) && preg_match('/^[0-9a-f]{8}$/', (string) $_GET['h']) ? (string) $_GET['h'] : null;
$card = null;
$name = null;   // tiedostonimi /og/-kansioon (vain tarkistetuista osista)

if (isset($_GET['s']) && preg_match('/^[a-z_]{1,40}$/', (string) $_GET['s'])) {
    require_once __DIR__ . '/includes/tapaukset.php';   // case_<slug>-kortit
    $card = jakokuva_sivu((string) $_GET['s'], $lang);
    $name = $_GET['s'] . '-' . $lang;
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
        $card = jakokuva_zina_kortti($r, $lang);
        $name = 'zina-' . (int) $r['id'] . '-' . $lang;
    }
}

/* Tuntematon kortti tai väärä tunniste (vanha tai keksitty osoite) → 404, ei tiedostoja levylle */
if ($card === null || ($h !== null && $h !== jakokuva_tunniste($card))) {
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
/* Tallennetaan myös tavalliseksi tiedostoksi: seuraavat haut palvelin jakaa suoraan (kuten .jpg:t) */
if ($h !== null && $name !== null) {
    $dir = __DIR__ . '/og';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755);
    }
    $static = $dir . '/' . $name . '-' . $h . '.png';
    if (!is_file($static) && @copy($f, $static . '.tmp')) {
        @rename($static . '.tmp', $static);
        @chmod($static, 0644);
    }
}
$etag = '"' . basename($f, '.png') . '"';
header('Content-Type: image/png');
header('Cache-Control: public, max-age=604800');
header('ETag: ' . $etag);
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    exit;
}
header('Content-Length: ' . filesize($f));
readfile($f);
