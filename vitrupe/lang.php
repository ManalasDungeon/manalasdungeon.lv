<?php
/**
 * Kielivalinta ja käännösten lataus.
 * Sisällytä TÄMÄ jokaisen sivun alkuun ENNEN mitään tulostusta.
 */

$supported = ['lv', 'en', 'fi'];
$default   = 'lv';

// Kieli tulee VAIN osoitteesta: /en/ ja /fi/ ohjautuvat .htaccess:ssa muotoon ?lang=xx.
// Juuri (ilman prefiksia/parametria) = latvia. Ei evastetta -> paluu latviaan toimii aina.
$lang = $_GET['lang'] ?? $default;
if (!in_array($lang, $supported, true)) {
    $lang = $default;
}

$L    = require __DIR__ . "/lang/$lang.php";
$BASE = 'https://manalasdungeon.lv/vitrupe/';

/** Käännös avaimella, esim. t('index.lead'). Palauttaa avaimen jos puuttuu. */
function t(string $key): string {
    global $L;
    $v = $L;
    foreach (explode('.', $key) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $key;
        $v = $v[$k];
    }
    return is_string($v) ? $v : $key;
}

/** HTML-turvallinen tulostus (attribuutteihin). */
function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/** Pääsivuston (manalasdungeon.lv) etusivu samalla kielellä: Vitrupelta pääsee kotiin. */
function md_url(string $lang): string {
    return 'https://manalasdungeon.lv/' . ($lang === 'lv' ? '' : '?lang=' . $lang);
}

/** Absoluuttinen URL sivulle: lv juuressa, en/fi prefiksillä (BASE/en/polku). */
function page_url(string $path, string $lang): string {
    global $BASE;
    $prefix = ($lang === 'lv') ? '' : $lang . '/';
    return $BASE . $prefix . $path;
}

/** Sisäinen linkki NYKYISELLÄ kielellä (navi/footer säilyttää kielen). */
function lurl(string $path): string {
    global $lang;
    return page_url($path, $lang);
}

/** hreflang-tagit hakukoneille. */
function hreflang_tags(string $path): string {
    global $supported;
    $out = '';
    foreach ($supported as $lg) {
        $out .= '<link rel="alternate" hreflang="' . $lg . '" href="' . e(page_url($path, $lg)) . "\">\n    ";
    }
    $out .= '<link rel="alternate" hreflang="x-default" href="' . e(page_url($path, 'lv')) . '">';
    return $out;
}

/** Cache-busting: lisää tiedoston muokkausaika ?v=... -parametriksi. */
function asset(string $path): string {
    $full = __DIR__ . '/' . ltrim($path, '/');
    $v = @filemtime($full) ?: time();
    return $path . '?v=' . $v;
}

/** Gallerian kuvan srcset: images/t (800w), images/k (1200w, scripts/vitrupe_kuvat.py) ja alkuperäinen (1800w).
 *  1200w-versio riittää puhelimen täyteen leveyteen, joten puhelin ei lataa 1800 px:n kuvaa. */
function kuva_srcset(string $img): string {
    $out = 'images/t/' . $img . '.webp 800w';
    if (is_file(__DIR__ . '/images/k/' . $img . '.webp')) {
        $out .= ', images/k/' . $img . '.webp 1200w';
    }
    return $out . ', images/' . $img . '.webp 1800w';
}

/** Turvaotsakkeet ja Content-Security-Policy — sama linja kuin pääsivuston includes/bootstrap.php:ssä.
 *  Lisäksi sallitaan Google Maps -upotus (frame-src). Sivuilla ei ole inline-skriptejä
 *  (JSON-LD ei ole suoritettava skripti), joten nonce ei ole tarpeen. */
function vitrupe_security_headers(): void
{
    if (headers_sent()) { return; }
    $policy = [
        "default-src 'self'",
        "script-src 'self'",
        "style-src 'self' 'unsafe-inline'",                // style="background-image:…" -attribuutit
        "img-src 'self' data:",
        "font-src 'self'",
        "media-src 'self'",
        "frame-src https://www.google.com https://maps.google.com",
        "connect-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'self'",
        'report-uri /csp-raportti.php',
    ];
    header('Content-Security-Policy: ' . implode('; ', $policy));
    // X-Frame-Options, nosniff, Referrer- ja Permissions-Policy tulevat sivuston .htaccess:stä (ei kahdesti)
}
vitrupe_security_headers();
