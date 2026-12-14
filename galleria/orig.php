<?php
declare(strict_types=1);
// Alkuperäisen kuvan lataus (vain jos config: original_download = true)
require __DIR__ . '/lib/bootstrap.php';
start_session();

if (!cfg('keep_originals', true) || !cfg('original_download', false) || !gallery_unlocked()) {
    http_response_code(404);
    exit;
}
$id = $_GET['id'] ?? '';
$photos = photos_all();
if (!valid_id($id) || empty($photos[$id]['oext'])) {
    http_response_code(404);
    exit;
}
$p = $photos[$id];
$file = media_path($p, 'o');
if (!is_file($file)) {
    http_response_code(404);
    exit;
}
session_write_close();
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file) ?: 'application/octet-stream';
$name = preg_replace('/[^\w.\- ]+/u', '_', $p['name'] ?: ($id . '.' . $p['oext']));
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Cache-Control: private, max-age=86400');
readfile($file);
