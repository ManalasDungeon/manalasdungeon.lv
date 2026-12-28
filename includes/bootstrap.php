<?php
/**
 * Yhteinen kerros kaikille sivuille: kieli, suojaus, osoitteet, <head>-palat ja turvaotsakkeet.
 * Rivien sisennys: ensimmäinen rivi tulee sivulta, muut parametrista $indent.
 * Käyttö sivun alussa:  require_once __DIR__ . '/includes/bootstrap.php';
 *
 * Funktiot:
 *   site_lang()                       kieli ?lang=-parametrista (sallittujen lista, oletus lv)
 *   h($s) / e($s)                     HTML-suojaus (htmlspecialchars, UTF-8)
 *   asset('tiedosto.css')             linkki + ?v=<muokkausaika> (välimuistin ohitus)
 *   page_url('sivu.php', $lang)       kanoninen osoite kieliversiolle ('' = etusivu)
 *   head_alternates($urlFn, $lang)    canonical + hreflang (lv, en, fi, x-default)
 *   head_fonts($preload)              omat fontit (fonts.css) + tärkeimmän fontin preload
 *   head_analytics()                  oma evästeetön kävijälaskuri (analytics.js → laskuri.php)
 *   csp_nonce()                       sivukohtainen tunniste inline-skripteille: <script nonce="<?= csp_nonce() ?>">
 *
 * Turvaotsakkeet (CSP ym.) lähetetään automaattisesti, kun tämä tiedosto ladataan.
 */
if (defined('MANALA_BOOT')) { return; }
define('MANALA_BOOT', true);

const SITE_URL          = 'https://manalasdungeon.lv/';
const SITE_LANGS        = ['lv', 'en', 'fi'];
const SITE_DEFAULT_LANG = 'lv';

/* Content-Security-Policy:
 *   false = Report-Only: rikkeet kirjataan lokiin (csp-raportti.php), mitään ei estetä
 *   true  = sääntö on voimassa ja selain estää kaiken muun
 * Ota käyttöön (true), kun loki on ollut tyhjä viikon tai pari. */
define('CSP_ENFORCE', true);              // define(), jotta PHPStan käsittelee tätä kytkimenä (dynamicConstantNames)
define('SITE_ROOT', dirname(__DIR__));
/* PHP:n kello Riian aikaan, ettei päiväys riipu palvelimen oletusasetuksesta (esim. etusivun uutispäiväys
   UNIX-ajasta: UTC-palvelimella klo 00–02 julkaistu näkyisi edellisenä päivänä). Galleria asettaa omansa. */
date_default_timezone_set('Europe/Riga');

function site_lang(): string
{
    $l = $_GET['lang'] ?? '';
    return (is_string($l) && in_array($l, SITE_LANGS, true)) ? $l : SITE_DEFAULT_LANG;
}

function h(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function e(?string $s): string { return h($s); }

/** Tiedoston osoite + muokkausaika, jotta selain hakee uuden version heti muutoksen jälkeen. */
function asset(string $path): string
{
    $v = @filemtime(SITE_ROOT . '/' . ltrim($path, '/')) ?: 1;
    return $path . '?v=' . $v;
}

/**
 * Kanoninen osoite: page_url('joga', 'en') → https://manalasdungeon.lv/joga?lang=en
 * Sivut ovat siistein osoittein ilman .php-päätettä (.htaccess: /joga avaa joga.php:n).
 * Jos kutsussa on vielä vanha muoto 'joga.php', pääte jätetään pois.
 */
const CLEAN_PAGES = ['arhitektura', 'blogi', 'celojums', 'cv', 'hronika', 'joga', 'karte', 'linkit', 'palaute', 'portfolio', 'pranajama',
                     'privatums', 'rss', 'statuss', 'vidzeme', 'viesu_gramata', 'api'];
/** Henkilökohtainen sivusto manāsvietās.lv (IDN, punycode). */
const MV_URL = 'https://xn--mansviets-7bbf.lv/';
/** manāsvietās.lv:lle siirretyt sivut: linkit vievät suoraan sinne, .htaccess ohjaa vanhat osoitteet 301:llä. */
const SIIRRETYT = ['joga', 'pranajama', 'vidzeme', 'karte', 'blogi', 'celojums', 'viesu_gramata', 'rss'];
function page_url(string $file, string $lang): string
{
    $sivu = preg_replace('/\.php$/', '', $file);
    if (in_array($sivu, SIIRRETYT, true)) {
        return MV_URL . $sivu . ($lang === SITE_DEFAULT_LANG ? '' : '?lang=' . $lang);
    }
    if (in_array($sivu, CLEAN_PAGES, true)) $file = $sivu;
    return SITE_URL . $file . ($lang === SITE_DEFAULT_LANG ? '' : '?lang=' . $lang);
}

/** canonical + hreflang kaikille kielille + x-default. $url = sivun oma osoitefunktio, esim. 'jg_url'. */
function head_alternates(callable $url, string $lang, string $indent = '    '): string
{
    $lines = ['<link rel="canonical" href="' . h($url($lang)) . '">'];
    foreach (SITE_LANGS as $lg) {
        $lines[] = '<link rel="alternate" hreflang="' . $lg . '" href="' . h($url($lg)) . '">';
    }
    $lines[] = '<link rel="alternate" hreflang="x-default" href="' . h($url(SITE_DEFAULT_LANG)) . '">';
    return implode("\n" . $indent, $lines) . "\n";
}

/**
 * "Siirry sisältöön" -ohituslinkki: ensimmäinen kohde sarkaimella, näkyy vain fokuksessa (yhteinen.css),
 * vie sivun <main id="sisalto" tabindex="-1"> -elementtiin valikkojen ja yläpalkkien ohi (WCAG 2.4.1).
 */
function ohituslinkki(string $lang): string
{
    $t = ['lv' => 'Pāriet uz saturu', 'en' => 'Skip to content', 'fi' => 'Siirry sisältöön'][$lang] ?? 'Pāriet uz saturu';
    return '<a class="ohitus" href="#sisalto">' . h($t) . '</a>';
}

/**
 * Selaimen yläpalkin väri (theme-color), yksi arvo kullekin ilmeelle:
 * 'viini' (pääsivuston viini- ja valokuvasivut), 'tumma' (kronikka, linkit), 'paate' (API, tila),
 * 'lippu' (etusivun Flow-teema). Juhlateemasivuilla (samhain, latvija18) ja Vitrupella on omansa.
 */
function teemavari(string $ilme = 'viini'): string
{
    $vari = ['viini' => '#8d2027', 'tumma' => '#3a0913', 'paate' => '#0d1117', 'lippu' => '#9e3039'][$ilme] ?? '#8d2027';
    return '<meta name="theme-color" content="' . $vari . '">';
}

/**
 * Etusivulle vievän linkin teksti, sama koko pääsivustolla: lyhyt (yläkulman painike, linkkikortti)
 * tai pitkä (sivun lopun painikkeet, palaute- ja 404-sivu).
 */
function koti_teksti(string $lang, bool $pitka = false): string
{
    $t = ['lv' => ['Sākumlapa', 'Atpakaļ uz sākumlapu'], 'en' => ['Home', 'Back to the home page'],
          'fi' => ['Etusivu', 'Takaisin etusivulle']];
    return ($t[$lang] ?? $t['lv'])[$pitka ? 1 : 0];
}

/**
 * Paluupainike (yhteinen.css .paluu), sama pilleri kuin kielivalitsimessa: 'tumma' kuvan tai tumman
 * taustan päällä, 'vaalea' paperisivuilla. $luokka = sivun oma sijoitusluokka (esim. .zinas-back).
 * Linkki saa oman nav-maamerkin, jotta se ei jää sivun rakenteen ulkopuolelle (axe: region).
 */
function takaisin_linkki(string $url, string $teksti, string $muunnelma = 'tumma', string $luokka = '', bool $nav = true): string
{
    $a = '<a class="paluu paluu--' . h($muunnelma) . ($luokka !== '' ? ' ' . h($luokka) : '') . '" href="' . h($url) . '">'
       . '<span class="paluu__nuoli" aria-hidden="true">&larr;</span> ' . h($teksti) . '</a>';
    /* oma nav-maamerkki (display: contents, ei vaikuta asetteluun); $nav = false, kun linkki on jo navin sisällä */
    return $nav ? '<nav class="paluu-nav" aria-label="' . h($teksti) . '">' . $a . '</nav>' : $a;
}

/**
 * Alatunniste, sama koko pääsivustolla (yhteinen.css .mdf): ensin sivun oma sisältö ($sisalto: huomautus,
 * painikkeet, yhteystiedot), lopuksi tekijänrivi aina samoin sanoin ja pienellä tunnuksella.
 * $muunnelma: 'tumma' (tummat ja valokuvataustat), 'vaalea' (paperisivut: CV, tietosuoja), 'paate' (API, tila).
 * $luokka = sivun oma asettelu- ja taustaluokka, $lisa = tekijänrivin perään tulevat linkit [osoite, teksti] (esim. RSS).
 * Etusivulla on oma tilapalkkinsa, Vitrupella oma alatunnisteensa (erillinen ilme).
 * @param list<array{0: string, 1: string}> $lisa
 */
function alatunniste(string $lang, string $muunnelma = 'tumma', string $luokka = '', string $sisalto = '', array $lisa = []): string
{
    $vuosi = (int) date('Y');
    $rivi = tunnus_svg() . '&copy; 2026' . ($vuosi > 2026 ? '–' . $vuosi : '')
          . ' <a href="' . h(page_url('', $lang)) . '">Marko Nakari</a> · Manalas Dungeon';
    foreach ($lisa as [$url, $teksti]) {
        $rivi .= ' · <a href="' . h($url) . '">' . h($teksti) . '</a>';
    }
    return '<footer class="mdf mdf--' . h($muunnelma) . ($luokka !== '' ? ' ' . h($luokka) : '') . '">'
         . $sisalto . '<p class="mdf__copy">' . $rivi . '</p></footer>';
}

/** Pieni lippu kielivalitsimeen (SVG, 18 × 12): emoji-liput näkyvät Windowsissa pelkkinä kirjaimina. */
function kielilippu(string $lang): string
{
    $kuva = [
        'lv' => '<rect width="18" height="12" fill="#9e3039"/><rect y="4.8" width="18" height="2.4" fill="#fff"/>',
        'en' => '<rect width="18" height="12" fill="#012169"/><path d="M0 0l18 12M18 0L0 12" stroke="#fff" stroke-width="2.4"/>'
              . '<path d="M0 0l18 12M18 0L0 12" stroke="#c8102e" stroke-width=".9"/><path d="M9 0v12M0 6h18" stroke="#fff" stroke-width="3.6"/>'
              . '<path d="M9 0v12M0 6h18" stroke="#c8102e" stroke-width="2"/>',
        'fi' => '<rect width="18" height="12" fill="#fff"/><path d="M0 6h18M6.5 0v12" stroke="#002f6c" stroke-width="3.2"/>',
    ][$lang] ?? '';
    return '<svg class="kv__lippu" viewBox="0 0 18 12" width="18" height="12" aria-hidden="true" focusable="false">' . $kuva . '</svg>';
}

/**
 * Kielivalitsin, yksi ja sama koko pääsivustolla (yhteinen.css .kv). Ulkoasu ilmeen mukaan:
 * 'tumma' (valokuva- ja viinitaustat), 'vaalea' (paperisivut: CV, tietosuoja), 'paate' (API, tila).
 * $luokka = sivun oma sijoitusluokka (esim. kiinteä yläkulma), $elementti = 'div', jos valitsin on jo <nav>:in sisällä.
 * Vitrupella on oma valitsimensa (erillinen ilme).
 * @param callable(string): string $url kieliversion osoite
 */
function kielivalitsin(string $lang, callable $url, string $muunnelma = 'tumma', string $luokka = '', string $elementti = 'nav'): string
{
    $nimi = ['lv' => 'Valoda', 'en' => 'Language', 'fi' => 'Kieli'][$lang] ?? 'Valoda';
    $el = $elementti === 'div' ? 'div' : 'nav';
    $out = '<' . $el . ' class="kv kv--' . h($muunnelma) . ($luokka !== '' ? ' ' . h($luokka) : '') . '"'
         . ($el === 'nav' ? ' aria-label="' . h($nimi) . '"' : '') . '>';
    foreach (SITE_LANGS as $lg) {
        $out .= '<a class="kv__k" href="' . h($url($lg)) . '" hreflang="' . $lg . '" lang="' . $lg . '"'
              . ($lg === $lang ? ' aria-current="page"' : '') . '>'
              . ($muunnelma === 'paate' ? '' : kielilippu($lg)) . strtoupper($lg) . '</a>';
    }
    return $out . '</' . $el . '>';
}

/** Omat fontit: preload otsikkofontille (näkyy heti) + kaikki @font-face-määrittelyt. */
/** @param string|list<string> $preload esiladattavat fonttitiedostot (latviankielinen sivu: myös latin-ext, jottei teksti hyppää kahdesti) */
function head_fonts(string|array $preload = 'playfair-display-latin-wght-normal.woff2', string $indent = '    '): string
{
    $lines = [];
    foreach ((array) $preload as $f) {
        if ($f !== '') {
            $lines[] = '<link rel="preload" href="/fonts/' . h($f) . '" as="font" type="font/woff2" crossorigin>';
        }
    }
    $lines[] = '<link rel="stylesheet" href="/' . h(asset('fonts.css')) . '">';
    $lines[] = '<link rel="stylesheet" href="/' . h(asset('yhteinen.css')) . '">';    // kaikille sivuille yhteiset osat (ohituslinkki)
    $lines[] = '<link rel="stylesheet" href="/' . h(asset('siirtymat.css')) . '">';   // sivujen väliset siirtymät
    $lines[] = '<link rel="stylesheet" href="/' . h(asset('tunnus.css')) . '">';      // Manalas Dungeon -tunnus (includes/tunnus.php)
    // Favicon ja kuvakkeet tunnuksesta (favicon.svg, favicon.ico 16/32/48, apple-touch-icon.png, site.webmanifest)
    $lines[] = '<link rel="icon" href="/favicon.ico" sizes="32x32">';
    $lines[] = '<link rel="icon" href="/favicon.svg" type="image/svg+xml">';
    $lines[] = '<link rel="apple-touch-icon" href="/apple-touch-icon.png">';
    $lines[] = '<link rel="manifest" href="/site.webmanifest">';
    // Dungeon Command Center (Ctrl+K): hakunappi ja dialogi kaikille sivuille (komento.js, komento.css, komennot.php)
    $lines[] = '<link rel="stylesheet" href="/' . h(asset('komento.css')) . '">';
    $lines[] = '<script src="/' . h(asset('komento.js')) . '" defer></script>';
    return implode("\n" . $indent, $lines) . "\n";
}

/** Oma kävijälaskuri: analytics.js lähettää sivun ja kielen laskuri.php:lle (ei evästeitä, ei ulkoisia palveluja). */
function head_analytics(string $indent = '    '): string
{
    return '<script src="/' . h(asset('analytics.js')) . '"></script>' . "\n";
}

/** Ylläpidon sähköpostiosoite (palautteet ja vieraskirjan ilmoitukset).
 *  Osoite on palvelimen mail_config.php-tiedostossa, ei versionhallinnassa (julkinen repo).
 *  Palauttaa tyhjän merkkijonon, jos tiedostoa ei ole tai osoite ei kelpaa. */
function admin_mail(): string
{
    static $to = null;
    if ($to === null) {
        $file = SITE_ROOT . '/mail_config.php';
        $cfg  = is_file($file) ? (require $file) : [];
        $to   = (is_array($cfg) && filter_var($cfg['to'] ?? '', FILTER_VALIDATE_EMAIL)) ? (string)$cfg['to'] : '';
    }
    return $to;
}

/**
 * Etusivun taustakuva vuodenajan mukaan: joulu-helmikuussa talvinen versio (lunta, jäätä, huurretta).
 * Palauttaa ['iso' => tietokoneen kuva, 'm' => puhelimen pystykuva].
 *
 * @return array{iso: string, m: string}
 */
function hero_bg(?int $kk = null): array
{
    $kk ??= (int) (new DateTime('now', new DateTimeZone('Europe/Helsinki')))->format('n');
    $talvi = in_array($kk, [12, 1, 2], true);
    return $talvi
        ? ['iso' => 'images/info_bg_talvi.webp', 'm' => 'images/info_bg_talvi_m.webp']
        : ['iso' => 'images/info_bg.webp',       'm' => 'images/info_bg_m.webp'];
}

/**
 * Etusivun kausikortti (leijuva tervehdyskortti), joka näytetään vain sen ajanjaksolla.
 * Kävijä sulkee kortin klikkaamalla; valinta tallentuu selaimen tallennustilaan
 * (localStorage: 'kartite_' . id), joten kortti ei palaa ennen kuin tallennustila tyhjennetään.
 * Uuden kortin saa lisäämällä rivin listaan; id:n on oltava uusi, jotta kortti näkyy myös
 * aiemman kortin sulkeneille.
 *
 * Kun kortti on suljettu, sivun yläreunaan laskeutuu havunauha ('nauha'), joka näkyy saman ajanjakson.
 *
 * @return array{id: string, kuva: string, kuva_pieni: string, nauha: string, teksti: list<string>, alt: array<string, string>}|null
 */
function kausikortti(?string $paiva = null): ?array
{
    $paiva ??= (new DateTime('now', new DateTimeZone('Europe/Helsinki')))->format('Y-m-d');
    $kortit = [
        [
            'id'         => 'ziema26',
            'alku'       => '2026-12-01',
            'loppu'      => '2026-12-26',
            'kuva'       => 'images/ziemassvetki26_720.webp',
            'kuva_pieni' => 'images/ziemassvetki26_480.webp',
            'nauha'      => 'images/havunauha26.webp',             // saumaton, vaakasuunnassa toistuva
            'teksti'     => ['Priecīgu', 'Ziemassvētku', 'gaidīšanu!'],   // animoitu tervehdys kuvan päällä
            'alt'        => [
                'lv' => 'Ziemassvētku kartīte: Marko sēž uz sniegota koka Vitrupes pludmalē. Priecīgus Ziemassvētkus!',
                'en' => 'Christmas card: Marko sitting on a snowy log on Vitrupe beach. Merry Christmas!',
                'fi' => 'Joulukortti: Marko istuu lumisella puunrungolla Vitrupen rannalla. Hyvää joulua!',
            ],
        ],
    ];
    foreach ($kortit as $k) {
        if ($paiva >= $k['alku'] && $paiva <= $k['loppu']) {
            unset($k['alku'], $k['loppu']);
            return $k;
        }
    }
    return null;
}

/**
 * Suomen itsenäisyyspäivä (6.12.): etusivu sinivalkoisena ja liehuva lippu.
 * Toistuu joka vuosi Suomen aikaa; vuodet lasketaan vuodesta 1917.
 * Kausikortti, havunauha ja värikäs lumisade jäävät päivän ajaksi pois.
 *
 * @return array{vuosi: int, vuotta: int}|null
 */
function itsenaisyyspaiva(?string $paiva = null): ?array
{
    $paiva ??= (new DateTime('now', new DateTimeZone('Europe/Helsinki')))->format('Y-m-d');
    if (!preg_match('/^(\d{4})-12-06$/', $paiva, $m) || (int) $m[1] < 1918) {
        return null;
    }
    $vuosi = (int) $m[1];
    return ['vuosi' => $vuosi, 'vuotta' => $vuosi - 1917];
}

// IP-osoitteen tiiviste pyyntörajoille: ip_tiiviste() — includes/ip.php (salainen avain verkkojuuren ulkopuolella)
require_once __DIR__ . '/ip.php';

/**
 * Istunto turvallisin evästeasetuksin: HttpOnly (ei JavaScriptille), SameSite=Lax
 * (ei mukana muiden sivustojen lähettämissä lomakkeissa) ja Secure HTTPS-yhteydellä.
 */
function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https,
                               'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

/**
 * Syntymäpäivä (etusivun 12.12.-animaatio): kalenterin numerorullat pysähtyvät ikään,
 * huomionauha ja kyltti "Šodien nestrādā". Toistuu joka vuosi Suomen aikaa.
 *
 * @return array{vuosi: int, ika: int}|null
 */
function syntymapaiva(string $syntymaaika, ?string $paiva = null): ?array
{
    $paiva ??= (new DateTime('now', new DateTimeZone('Europe/Helsinki')))->format('Y-m-d');
    if (!preg_match('/^(\d{4})-(\d{2}-\d{2})$/', $syntymaaika, $s)
        || !preg_match('/^(\d{4})-(\d{2}-\d{2})$/', $paiva, $p)
        || $s[2] !== $p[2] || (int) $p[1] <= (int) $s[1]) {
        return null;
    }
    return ['vuosi' => (int) $p[1], 'ika' => (int) $p[1] - (int) $s[1]];
}

/**
 * Etusivun flow-ulkoasu (karmiininpunainen ja valkoinen, hengityksen rytmissä) joulukauden jälkeen.
 * Päällä 27.12.2026 alkaen; joulukausi (kausikortti) päättyy 26.12.
 */
function flow_teema(?string $paiva = null): bool
{
    $paiva ??= (new DateTime('now', new DateTimeZone('Europe/Helsinki')))->format('Y-m-d');
    return $paiva >= '2026-12-27';
}

/**
 * Etusivun aloitusnäkymä (tunnus, nimi ja latvju zīmes -kaari; linkit esiin napautuksella) oli käytössä
 * 26.12.2026 asti (Manan päätös 26.12.: jätetään pois Flow-ulkoasun alkaessa). ?intro näyttää sen yhä
 * esikatseluna ja testeissä (checkKotiIntro).
 */
function aloitusnakyma_kaytossa(?string $paiva = null, bool $esikatselu = false): bool
{
    $paiva ??= (new DateTime('now', new DateTimeZone('Europe/Helsinki')))->format('Y-m-d');
    return $esikatselu || $paiva < '2026-12-27';
}

/**
 * Etusivun juhla- ja kausiteemat yhdellä kertaa, etusijajärjestyksessä:
 * 6.12. itsenäisyyspäivä ja 12.12. syntymäpäivä > kausikortti (joulu) > Flow.
 * Flow on pysyvä pohjailme 27.12.2026 alkaen, mutta väistää juhlapäivät ja kausikortin, joten
 * esim. 6.12.2027 sivulla on vain sinivalkoinen teema eikä samalla Flow'n tyylejä ja teemaväriä.
 *
 * @param list<string> $esikatselu 'fi6', 'sd12', 'flow' (?fi6preview, ?sd12preview, ?flowpreview)
 * @return array{fi6: ?array<string, mixed>, sd: ?array<string, mixed>, kartite: ?array<string, mixed>, flow: bool}
 */
function etusivun_teemat(string $syntymaaika, ?string $paiva = null, array $esikatselu = []): array
{
    $paiva ??= (new DateTime('now', new DateTimeZone('Europe/Helsinki')))->format('Y-m-d');
    $vuosi = substr($paiva, 0, 4);
    $flowEsikatselu = in_array('flow', $esikatselu, true);
    $fi6 = itsenaisyyspaiva($paiva) ?? (in_array('fi6', $esikatselu, true) ? itsenaisyyspaiva($vuosi . '-12-06') : null);
    $sd = $flowEsikatselu ? null : (syntymapaiva($syntymaaika, $paiva)
        ?? (in_array('sd12', $esikatselu, true) ? syntymapaiva($syntymaaika, $vuosi . '-12-12') : null));
    $kartite = ($fi6 || $sd || $flowEsikatselu) ? null : kausikortti($paiva);
    $flow = (flow_teema($paiva) || $flowEsikatselu) && !$fi6 && !$sd && !$kartite;
    return ['fi6' => $fi6, 'sd' => $sd, 'kartite' => $kartite, 'flow' => $flow];
}

/** Satunnainen tunniste (nonce) tämän sivunlatauksen inline-skripteille. */
function csp_nonce(): string
{
    static $nonce = null;
    return $nonce ??= base64_encode(random_bytes(16));
}

/**
 * Content-Security-Policy-direktiivit. $enforce = false → Report-Only, jossa frame-ancestors ei toimi.
 * Erillään lähetyksestä, jotta testi (TurvaotsakkeetTest) voi tarkistaa säännön.
 * @return list<string>
 */
function csp_policy(string $nonce, bool $enforce = CSP_ENFORCE): array
{
    $policy = [
        "default-src 'self'",
        "script-src 'self' 'nonce-{$nonce}'",
        "style-src 'self' 'unsafe-inline'",                // style="--i:…" -attribuutit ja <style>-lohkot
        "img-src 'self' data:",
        "font-src 'self'",
        "connect-src 'self'",                                   // vain oma palvelin (laskuri.php, palaute)
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
    ];
    if ($enforce) { $policy[] = "frame-ancestors 'self'"; }    // ei toimi Report-Only-tilassa
    $policy[] = 'report-uri /csp-raportti.php';
    return $policy;
}

/** CSP-otsake. Kutsutaan automaattisesti alla. */
function send_security_headers(): void
{
    if (headers_sent()) { return; }
    header((CSP_ENFORCE ? 'Content-Security-Policy: ' : 'Content-Security-Policy-Report-Only: ') . implode('; ', csp_policy(csp_nonce())));
    // X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy ja HSTS tulevat vain
    // .htaccess:stä: LiteSpeed ei korvaa PHP:n otsakkeita vaan lähettäisi molemmat ("nosniff, nosniff").
}
send_security_headers();

// Jakokuvat (og:image): kortit, osoitteet ja meta-tagit — includes/jakokuva.php
require_once __DIR__ . '/jakokuva.php';
// Rakenteinen data (schema.org): henkilö, sivusto, sivu ja murupolku — includes/henkilo.php
require_once __DIR__ . '/henkilo.php';

// Manalas Dungeon -tunnus: tunnus_svg() — includes/tunnus.php
require_once __DIR__ . '/tunnus.php';
// Tietokantakatkon "palaa pian" -sivu (503) tietokantaa käyttäville sivuille: katko_suoja()
require_once __DIR__ . '/katko.php';
