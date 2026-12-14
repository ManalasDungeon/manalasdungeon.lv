<?php
declare(strict_types=1);

const LANGS = ['fi' => 'Suomi', 'lv' => 'Latviešu', 'en' => 'English'];

$GLOBALS['I18N'] = [
    'fi' => [
        'albums' => 'Albumit', 'all' => 'Kaikki kuvat', 'other' => 'Muut kuvat',
        'back' => 'Albumit', 'empty' => 'Täällä ei ole vielä kuvia.', 'notfound' => 'Albumia ei löytynyt.',
        'prev' => 'Edelliset', 'next' => 'Seuraavat', 'page' => 'Sivu %d / %d',
        'gate_title' => 'Galleria on suojattu', 'gate_text' => 'Syötä salasana nähdäksesi kuvat.',
        'password' => 'Salasana', 'signin' => 'Kirjaudu', 'signout' => 'Kirjaudu ulos',
        'wrong' => 'Väärä salasana.', 'locked' => 'Liian monta yritystä. Yritä uudelleen %d min kuluttua.',
        'expired' => 'Istunto vanhentui. Yritä uudelleen.',
        'close' => 'Sulje', 'zoom' => 'Zoomaa', 'prev_img' => 'Edellinen', 'next_img' => 'Seuraava',
        'error_img' => 'Kuvaa ei voitu ladata.', 'download' => 'Lataa alkuperäinen',
        'months' => ['tammikuu', 'helmikuu', 'maaliskuu', 'huhtikuu', 'toukokuu', 'kesäkuu',
            'heinäkuu', 'elokuu', 'syyskuu', 'lokakuu', 'marraskuu', 'joulukuu'],
    ],
    'lv' => [
        'albums' => 'Albumi', 'all' => 'Visas fotogrāfijas', 'other' => 'Citas fotogrāfijas',
        'back' => 'Albumi', 'empty' => 'Šeit vēl nav fotogrāfiju.', 'notfound' => 'Albums nav atrasts.',
        'prev' => 'Iepriekšējās', 'next' => 'Nākamās', 'page' => 'Lapa %d no %d',
        'gate_title' => 'Galerija ir aizsargāta', 'gate_text' => 'Ievadiet paroli, lai skatītu fotogrāfijas.',
        'password' => 'Parole', 'signin' => 'Pieteikšanās', 'signout' => 'Iziet',
        'wrong' => 'Nepareiza parole.', 'locked' => 'Pārāk daudz mēģinājumu. Mēģiniet vēlreiz pēc %d min.',
        'expired' => 'Sesija beigusies. Mēģiniet vēlreiz.',
        'close' => 'Aizvērt', 'zoom' => 'Tuvināt', 'prev_img' => 'Iepriekšējā', 'next_img' => 'Nākamā',
        'error_img' => 'Attēlu neizdevās ielādēt.', 'download' => 'Lejupielādēt oriģinālu',
        'months' => ['janvāris', 'februāris', 'marts', 'aprīlis', 'maijs', 'jūnijs',
            'jūlijs', 'augusts', 'septembris', 'oktobris', 'novembris', 'decembris'],
    ],
    'en' => [
        'albums' => 'Albums', 'all' => 'All photos', 'other' => 'Other photos',
        'back' => 'Albums', 'empty' => 'No photos here yet.', 'notfound' => 'Album not found.',
        'prev' => 'Previous', 'next' => 'Next', 'page' => 'Page %d of %d',
        'gate_title' => 'This gallery is protected', 'gate_text' => 'Enter the password to view the photos.',
        'password' => 'Password', 'signin' => 'Sign in', 'signout' => 'Sign out',
        'wrong' => 'Wrong password.', 'locked' => 'Too many attempts. Try again in %d min.',
        'expired' => 'Session expired. Please try again.',
        'close' => 'Close', 'zoom' => 'Zoom', 'prev_img' => 'Previous', 'next_img' => 'Next',
        'error_img' => 'The image could not be loaded.', 'download' => 'Download original',
        'months' => ['January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'],
    ],
];

function lang(): string
{
    static $lang = null;
    if ($lang !== null) {
        return $lang;
    }
    $q = $_GET['lang'] ?? null;
    if (is_string($q) && isset(LANGS[$q])) {
        $lang = $q;
        if (!headers_sent()) {
            setcookie('glang', $q, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']);
        }
        return $lang;
    }
    $c = $_COOKIE['glang'] ?? null;
    $lang = (is_string($c) && isset(LANGS[$c])) ? $c : (string) cfg('default_lang', 'fi');
    if (!isset(LANGS[$lang])) {
        $lang = 'fi';
    }
    return $lang;
}

function t(string $key, ...$args): string
{
    $s = $GLOBALS['I18N'][lang()][$key] ?? $GLOBALS['I18N']['fi'][$key] ?? $key;
    return $args ? vsprintf($s, $args) : $s;
}

/** Kielikohtainen asetus: merkkijono tai taulukko ['fi' => ..., 'lv' => ..., 'en' => ...] */
function cfg_text(string $key, string $default = ''): string
{
    $v = cfg($key, $default);
    if (is_array($v)) {
        $v = $v[lang()] ?? $v['fi'] ?? reset($v);
    }
    return (string) $v;
}

function site_title(): string
{
    return cfg_text('site_title', 'Galleria');
}

function site_subtitle(): string
{
    return cfg_text('site_subtitle');
}

function t_count(int $n): string
{
    switch (lang()) {
        case 'lv':
            return $n . ' ' . (($n % 10 === 1 && $n % 100 !== 11) ? 'fotogrāfija' : 'fotogrāfijas');
        case 'en':
            return $n . ' ' . ($n === 1 ? 'photo' : 'photos');
        default:
            return $n . ' ' . ($n === 1 ? 'kuva' : 'kuvaa');
    }
}

function t_albums(int $n): string
{
    switch (lang()) {
        case 'lv':
            return $n . ' ' . (($n % 10 === 1 && $n % 100 !== 11) ? 'albums' : 'albumi');
        case 'en':
            return $n . ' ' . ($n === 1 ? 'album' : 'albums');
        default:
            return $n . ' ' . ($n === 1 ? 'albumi' : 'albumia');
    }
}

function t_month(int $ts): string
{
    $m = $GLOBALS['I18N'][lang()]['months'][(int) date('n', $ts) - 1];
    return (lang() === 'en' ? $m : mb_convert_case($m, MB_CASE_TITLE)) . ' ' . date('Y', $ts);
}

function t_date(int $ts): string
{
    switch (lang()) {
        case 'en':
            return date('j M Y', $ts);
        case 'lv':
            return date('d.m.Y.', $ts);
        default:
            return date('j.n.Y', $ts);
    }
}

/** Nykyinen kysely, jossa muutettuja parametreja. */
function qs(array $change = []): string
{
    $q = array_intersect_key($_GET, array_flip(['a', 'p']));
    foreach ($change as $k => $v) {
        if ($v === null) {
            unset($q[$k]);
        } else {
            $q[$k] = $v;
        }
    }
    return $q ? '?' . http_build_query($q) : '?';
}
