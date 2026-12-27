<?php
/* PHP:n kehityspalvelimen reititin: jäljittelee .htaccess-sääntöjä, joita php -S ei lue. */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
/* .htaccess: tietoturvaotsakkeet kaikille vastauksille (tuotannossa ainoa lähde, PHP ei lähetä niitä) */
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
$root = $_SERVER['DOCUMENT_ROOT'];
/* Ziņas-päivityksen sivu: /blogi/12-otsikko → zina.php?id=12 */
if (preg_match('#^/blogi/([0-9]+)(-[a-z0-9-]*)?/?$#', $path, $m)) {
    $_GET['id'] = $m[1];
    $_SERVER['SCRIPT_NAME'] = '/zina.php';
    chdir($root);
    require $root . '/zina.php';
    return true;
}
/* robots.txt → robots.php */
if ($path === '/robots.txt') {
    require $root . '/robots.php';
    return true;
}
/* Jakokuvat: /og/statuss-fi-1a2b3c4d.png → og.php (ellei tiedostoa jo ole) */
if (preg_match('#^/og/(?:zina-([0-9]+)|([a-z_]+))-(lv|en|fi)(?:-([0-9a-f]{8}))?\.png$#', $path, $m) && !is_file($root . $path)) {
    if ($m[1] !== '') { $_GET['zina'] = $m[1]; } else { $_GET['s'] = $m[2]; }
    $_GET['lang'] = $m[3];
    $_GET['h'] = $m[4] ?? '';
    chdir($root);
    require $root . '/og.php';
    return true;
}
/* Julkinen API: /api/v1/... → api_v1.php */
if (preg_match('#^/api/v1(/.*)?$#', $path)) {
    $_SERVER['SCRIPT_NAME'] = '/api_v1.php';
    chdir($root);
    require $root . '/api_v1.php';
    return true;
}
/* Portfolion case-tarinat: /portfolio/statuss → tapaus.php?t=statuss */
if (preg_match('#^/portfolio/([a-z0-9-]+)/?$#', $path, $m)) {
    $_GET['t'] = $m[1];
    $_SERVER['SCRIPT_NAME'] = '/tapaus.php';
    chdir($root);
    require $root . '/tapaus.php';
    return true;
}
/* Sivukartta: /sitemap.xml → sitemap.php */
if ($path === '/sitemap.xml') {
    chdir($root);
    require $root . '/sitemap.php';
    return true;
}

/* Siistit osoitteet: /blogi → blogi.php (RewriteRule ^(…)$ $1.php [L,QSA]) */
$siistit = 'api|arhitektura|blogi|celojums|cv|hronika|joga|karte|pranajama|linkit|palaute|portfolio|privatums|rss|statuss|vidzeme|viesu_gramata';
if (preg_match('#^/(' . $siistit . ')/$#', $path, $m)) {          // /blogi/ → 301 /blogi
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: /' . $m[1] . ($qs !== '' ? '?' . $qs : ''), true, 301);
    return true;
}
if (preg_match('#^/(' . $siistit . ')$#', $path, $m)) {
    $_SERVER['SCRIPT_NAME'] = '/' . $m[1] . '.php';
    $_SERVER['SCRIPT_FILENAME'] = $root . '/' . $m[1] . '.php';
    chdir($root);
    require $root . '/' . $m[1] . '.php';
    return true;
}
if ($path === '/chronicle' || $path === '/chronicle/') { header('Location: https://manalasdungeon.lv/hronika', true, 301); return true; }   // .htaccess
if ($path === '/') { require $root . '/index.php'; return true; }

/* vitrupe/.htaccess: kieliprefiksit /vitrupe/en/ ja /vitrupe/fi/ */
if (preg_match('#^/vitrupe/(en|fi)/(images|css|js|audio)/(.+)$#', $path, $m)) {   // resurssit oikeisiin kansioihin
    $file = $root . '/vitrupe/' . $m[2] . '/' . $m[3];
    if (!is_file($file)) { http_response_code(404); return true; }
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'webp' => 'image/webp', 'jpg' => 'image/jpeg',
              'png' => 'image/png', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg'];
    header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    readfile($file);
    return true;
}
if (preg_match('#^/vitrupe/(en|fi)/?$#', $path, $m)) {                             // /vitrupe/en/ -> index.php?lang=en
    $_GET['lang'] = $m[1];
    require $root . '/vitrupe/index.php';
    return true;
}
if (preg_match('#^/vitrupe/(en|fi)/([A-Za-z0-9_-]+\.php)$#', $path, $m)) {        // /vitrupe/en/kuvat.php -> kuvat.php?lang=en
    $_GET['lang'] = $m[1];
    require $root . '/vitrupe/' . $m[2];
    return true;
}
if ($path === '/vitrupe/' || $path === '/vitrupe') { require $root . '/vitrupe/index.php'; return true; }
return false;                                         // muut tiedostot sellaisenaan
