<?php
/**
 * komennot.php — Dungeon Command Centerin (komento.js) hakemisto JSON-muodossa: ?lang=lv|en|fi.
 * Sivut, toiminnot ja case-tarinat (includes/komento.php). Välimuistissa 10 min, ETag.
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/komento.php';

$lang = (string) ($_GET['lang'] ?? SITE_DEFAULT_LANG);
if (!in_array($lang, SITE_LANGS, true)) { $lang = SITE_DEFAULT_LANG; }
$body = json_encode(komento_hakemisto($lang), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
$etag = '"' . substr(sha1($body), 0, 20) . '"';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: public, max-age=600');
header('ETag: ' . $etag);
header('X-Robots-Tag: noindex');
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}
echo $body;
