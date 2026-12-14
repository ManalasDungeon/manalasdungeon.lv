<?php
declare(strict_types=1);
require dirname(__DIR__) . '/lib/bootstrap.php';
require APP_ROOT . '/lib/image.php';
require APP_ROOT . '/lib/import.php';
start_session();
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

function out(array $d, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    out(['ok' => false, 'msg' => 'POST vaaditaan'], 405);
}
if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    out(['ok' => false, 'msg' => 'Tiedosto ylittää palvelimen post_max_size-rajan (' . ini_get('post_max_size') . ')'], 413);
}
if (!is_admin()) {
    out(['ok' => false, 'msg' => 'Istunto päättyi – kirjaudu uudelleen'], 403);
}
if (!csrf_check($_SERVER['HTTP_X_CSRF'] ?? null)) {
    out(['ok' => false, 'msg' => 'CSRF-tarkistus epäonnistui – lataa sivu uudelleen'], 403);
}
session_write_close();   // ei lukita istuntoa pitkien käsittelyjen ajaksi

$albums = albums_all();
$action = (string) ($_GET['action'] ?? '');

switch ($action) {
    case 'album_create':
        $id = album_find_or_create((string) ($_POST['name'] ?? ''));
        if ($id === '') {
            out(['ok' => false, 'msg' => 'Anna albumille nimi']);
        }
        out(['ok' => true, 'id' => $id, 'name' => albums_all()[$id]['name']]);

    case 'upload':
        $f = $_FILES['photo'] ?? null;
        if (!is_array($f) || is_array($f['error'])) {
            out(['ok' => false, 'msg' => 'Tiedosto puuttuu']);
        }
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $msgs = [
                UPLOAD_ERR_INI_SIZE   => 'Tiedosto ylittää upload_max_filesize-rajan (' . ini_get('upload_max_filesize') . ')',
                UPLOAD_ERR_FORM_SIZE  => 'Tiedosto on liian suuri',
                UPLOAD_ERR_PARTIAL    => 'Lataus keskeytyi',
                UPLOAD_ERR_NO_FILE    => 'Ei tiedostoa',
                UPLOAD_ERR_NO_TMP_DIR => 'Palvelimelta puuttuu tmp-kansio',
                UPLOAD_ERR_CANT_WRITE => 'Levylle ei voi kirjoittaa',
            ];
            out(['ok' => false, 'msg' => $msgs[$f['error']] ?? ('Latausvirhe ' . $f['error'])]);
        }
        if (!is_uploaded_file($f['tmp_name'])) {
            out(['ok' => false, 'msg' => 'Virheellinen lataus']);
        }
        $name = basename(str_replace('\\', '/', (string) $f['name']));
        if (!img_is_candidate($name) && !@getimagesize($f['tmp_name'])) {
            out(['ok' => false, 'msg' => 'Ei tuettu kuvatiedosto']);
        }
        $album = (string) ($_POST['album'] ?? '');
        if ($album !== '' && !isset($albums[$album])) {
            $album = '';
        }
        $meta = ['album' => $album];
        $lm = (int) ($_POST['lastModified'] ?? 0);   // JS: File.lastModified (ms)
        if ($lm > 0) {
            $meta['fallback_taken'] = intdiv($lm, 1000);
        }
        $r = photo_ingest($f['tmp_name'], $name, $meta);
        out(['ok' => !in_array($r['status'], ['error', 'quota'], true)] + $r);

    case 'import_step':
        $album = (string) ($_POST['album'] ?? '');
        if ($album !== '' && !isset($albums[$album])) {
            $album = '';
        }
        out(import_step(($_POST['folders'] ?? '1') === '1', $album));

    case 'import_clear':
        out(['ok' => true, 'removed' => import_clear()]);

    default:
        out(['ok' => false, 'msg' => 'Tuntematon toiminto'], 400);
}
