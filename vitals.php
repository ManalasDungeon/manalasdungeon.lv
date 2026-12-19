<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/tilasto.php';
require_once __DIR__ . '/includes/vitals.php';
/**
 * vitals.php — Web Vitals -mittausten vastaanotto (analytics.js lähettää, kun kävijä poistuu sivulta).
 * Samat säännöt kuin laskuri.php:ssä: vain tältä sivustolta, ei robotteja, vain sivuston todelliset sivut.
 * Vastaa aina 204 (ei sisältöä) — kävijälle ei näy mitään, vaikka mittaus hylättäisiin.
 */
header('Cache-Control: no-store');

$valmis = static function (): never { http_response_code(204); exit; };

if ($_SERVER['REQUEST_METHOD'] !== 'POST') $valmis();

$host   = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
$site   = (string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
$oma = $origin !== '' ? strtolower((string)parse_url($origin, PHP_URL_HOST)) === preg_replace('/:\d+$/', '', $host)
                      : $site === 'same-origin';
if (!$oma || tilasto_robotti((string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) $valmis();

$luvut = vitals_luvut($_POST);
if ($luvut === null) $valmis();

require __DIR__ . '/db_config.php';

try {
    $zinaOlemassa = static function (int $id): bool {
        $q = db()->prepare("SELECT 1 FROM zinas WHERE id = ? AND publicets = 1 AND kategorija = 'zina'");
        $q->execute([$id]);
        return (bool)$q->fetchColumn();
    };
    $sivu = tilasto_polku((string)($_POST['p'] ?? ''), $zinaOlemassa);
    if ($sivu !== null) {
        vitals_tallenna(db(), $sivu, $luvut);
    }
} catch (Throwable $e) {
    error_log('vitals.php: ' . $e->getMessage());
}
$valmis();
