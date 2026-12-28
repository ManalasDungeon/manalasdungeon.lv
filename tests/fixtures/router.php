<?php
/* PHP:n kehityspalvelimen reititin: jäljittelee .htaccess-sääntöjä, joita php -S ei lue. */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
/* .htaccess: tietoturvaotsakkeet kaikille vastauksille (tuotannossa ainoa lähde, PHP ei lähetä niitä) */
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
$root = $_SERVER['DOCUMENT_ROOT'];
/* manāsvietās.lv:lle siirretyt sivut (12/2026): .htaccess ja vitrupe/.htaccess ohjaavat 301:llä samaan polkuun */
$qs = $_SERVER['QUERY_STRING'] ?? '';
if (preg_match('#^/(joga|pranajama|vidzeme|karte|blogi|celojums|viesu_gramata|rss)(\.php)?/?$#', $path, $m)) {
    header('Location: https://xn--mansviets-7bbf.lv/' . $m[1] . ($qs !== '' ? '?' . $qs : ''), true, 301);
    return true;
}
if (preg_match('#^/blogi/([0-9]+)(-[a-z0-9-]*)?/?$#', $path, $m)) {
    header('Location: https://xn--mansviets-7bbf.lv/blogi/' . $m[1] . ($m[2] ?? '') . ($qs !== '' ? '?' . $qs : ''), true, 301);
    return true;
}
if (str_starts_with($path, '/vitrupe/') && !str_starts_with($path, '/vitrupe/data/') || $path === '/vitrupe') {
    header('Location: https://xn--mansviets-7bbf.lv' . ($path === '/vitrupe' ? '/vitrupe/' : $path) . ($qs !== '' ? '?' . $qs : ''), true, 301);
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

/* Siistit osoitteet: /cv → cv.php (RewriteRule ^(…)$ $1.php [L,QSA]) */
$siistit = 'api|arhitektura|cv|hronika|linkit|palaute|portfolio|privatums|statuss';
if (preg_match('#^/(' . $siistit . ')/$#', $path, $m)) {          // /cv/ → 301 /cv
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

return false;                                         // muut tiedostot sellaisenaan
