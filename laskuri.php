<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/tilasto.php';
/**
 * laskuri.php — oma kävijälaskuri. analytics.js lähettää tänne sivun osoitteen ja kielen
 * (sekä nimetyt tapahtumat, kuten linkkiklikkaukset). Ei evästeitä, ei IP-osoitteita.
 * Vastaa aina 204 (ei sisältöä) — kävijälle ei näy mitään, vaikka pyyntö hylättäisiin.
 */
header('Cache-Control: no-store');

$valmis = static function (): never { http_response_code(204); exit; };

if ($_SERVER['REQUEST_METHOD'] !== 'POST') $valmis();

// Vain tältä sivustolta (selain lähettää Origin-otsakkeen POST-pyynnöissä)
$host   = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
$site   = (string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
$oma = $origin !== '' ? strtolower((string)parse_url($origin, PHP_URL_HOST)) === preg_replace('/:\d+$/', '', $host)
                      : $site === 'same-origin';
if (!$oma || tilasto_robotti((string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) $valmis();

$valoda = in_array($_POST['k'] ?? '', SITE_LANGS, true) ? $_POST['k'] : SITE_DEFAULT_LANG;
$veids  = ($_POST['t'] ?? '') === 'tapahtuma' ? 'tapahtuma' : 'sivu';

require __DIR__ . '/db_config.php';

$zinaOlemassa = static function (int $id): bool {
    $q = db()->prepare("SELECT 1 FROM zinas WHERE id = ? AND publicets = 1 AND kategorija = 'zina'");
    $q->execute([$id]);
    return (bool)$q->fetchColumn();
};

if ($veids === 'sivu') {
    $objekts = tilasto_polku((string)($_POST['p'] ?? ''), $zinaOlemassa);
} else {
    $nimi   = (string)($_POST['n'] ?? '');
    $kohde  = strtolower((string)($_POST['c'] ?? ''));
    $muoto  = TILASTO_TAPAHTUMAT[$nimi] ?? null;
    $objekts = ($muoto !== null && preg_match($muoto, $kohde)) ? $nimi . ($kohde !== '' ? ':' . $kohde : '') : null;
}

if ($objekts !== null) {
    try {
        tilasto_lisaa(db(), $veids, $objekts, $valoda);
    } catch (Throwable $e) {
        error_log('laskuri.php: ' . $e->getMessage());
    }
}
$valmis();
