<?php
/**
 * Jakokuvat (Open Graph, 1200 × 630) sivuille ja ziņas-päivityksille: PHP GD + FreeType.
 * Kuva piirretään kerran ja tallennetaan data/og/-kansioon; sama sisältö → sama tiedosto.
 * Fontit: fonts/og/ (Playfair Display, JetBrains Mono, Nunito Sans; OFL, latin + latin-ext).
 */

const JK_W = 1200;
const JK_H = 630;
const JK_VERSIO = 1;   // nosta, kun ulkoasu muuttuu → vanhat välimuistikuvat vaihtuvat
/* Repoon valmiiksi piirretyt kuvat jaetaan GitHubin kautta: LinkedInin kuvanhaku ei tavoita
   tätä palvelinta (sivut se hakee), muut palvelut saavat kuvat kummasta tahansa. */
const JK_ULKOINEN = 'https://raw.githubusercontent.com/ManalasDungeon/manalasdungeon.lv/main/';

/**
 * Kaikki sivukortit (ziņas-päivitysten kortit tehdään palvelimella haettaessa).
 * @return list<string>
 */
function jakokuva_sivut(): array
{
    $s = ['statuss', 'arhitektura', 'cv', 'api', 'vidzeme', 'karte', 'hronika', 'viesu_gramata'];
    if (function_exists('tapaus_slugit')) {
        foreach (tapaus_slugit() as $t) {
            $s[] = 'case_' . $t;
        }
    }
    return $s;
}

/**
 * Repossa olevan tiedoston (esim. og/…png, images/…jpg) osoite GitHubin kautta,
 * tai sivuston oma osoite, jos tiedostoa ei ole repossa.
 */
function jakokuva_ulkoinen(string $polku): string
{
    return is_file(dirname(__DIR__) . '/' . $polku) ? JK_ULKOINEN . $polku : SITE_URL . $polku;
}

/**
 * Sivujen kortit: [kicker, otsikko, alaotsikko, tagit, korostusväri] kielittäin.
 * @return array{kicker: string, title: string, sub: string, tags: list<string>, accent: string}|null
 */
function jakokuva_sivu(string $s, string $lang): ?array
{
    $k = [
        'statuss' => [
            'accent' => '#3fb950', 'tags' => ['Python', 'PHP 8.4', 'cron', 'CloudLinux'],
            'lv' => ['STATUSS · TIEŠRAIDE', 'Serveris un vietne reāllaikā', 'Slodze, atbildes laiks, datplūsma, fona uzdevumi un drošība — atjaunojas ik pēc 5 minūtēm.'],
            'en' => ['STATUS · LIVE', 'Server and site, live', 'Load, response time, traffic, background jobs and security — refreshed every 5 minutes.'],
            'fi' => ['TILA · SUORANA', 'Palvelin ja sivusto reaaliajassa', 'Kuorma, vasteaika, liikenne, taustatyöt ja tietoturva — päivittyy 5 minuutin välein.'],
        ],
        'arhitektura' => [
            'accent' => '#58a6ff', 'tags' => ['PHP 8.4', 'MySQL', 'WebAuthn', 'Python', 'CI'],
            'lv' => ['ARHITEKTŪRA', 'Kā šī vietne ir uzbūvēta', 'Datu plūsma, drošība, testi un projekta izaugsme — bez CMS un ietvara.'],
            'en' => ['ARCHITECTURE', 'How this site is built', 'Data flow, security, tests and the growth of the project — no CMS, no framework.'],
            'fi' => ['ARKKITEHTUURI', 'Miten tämä sivusto on rakennettu', 'Tietovirta, tietoturva, testit ja projektin kasvu — ilman julkaisujärjestelmää ja kehystä.'],
        ],
        'cv' => [
            'accent' => '#e3b341', 'tags' => ['PHP', 'JavaScript', 'Python', 'C#', 'Kotlin'],
            'lv' => ['CV', 'Marko Nakari — programmatūras izstrādātājs', 'Tīmekļa izstrāde ar PHP un MySQL, piekļūstamība un drošība.'],
            'en' => ['CV', 'Marko Nakari — software developer', 'Web development with PHP and MySQL, accessibility and security.'],
            'fi' => ['CV', 'Marko Nakari — ohjelmistokehittäjä', 'Web-kehitys PHP:llä ja MySQL:llä, saavutettavuus ja tietoturva.'],
        ],
        'api' => [
            'accent' => '#58a6ff', 'tags' => ['REST', 'OpenAPI 3.1', 'JSON', 'ETag', 'CORS'],
            'lv' => ['API', 'Publiskais JSON API', 'Statuss, kvalitāte, laikapstākļi un ziņas — bez atslēgas, ar OpenAPI aprakstu un izmēģināšanu pārlūkā.'],
            'en' => ['API', 'Public JSON API', 'Status, quality, weather and news — no key, with an OpenAPI description and try-it-now in the browser.'],
            'fi' => ['API', 'Julkinen JSON-rajapinta', 'Tila, laatu, sää ja päivitykset — ei avainta, OpenAPI-kuvaus ja kokeilu suoraan selaimessa.'],
        ],
        'vidzeme' => [
            'accent' => '#58a6ff', 'tags' => ['Open-Meteo', 'LVĢMC', 'Python'],
            'lv' => ['VIDZEME', 'Laikapstākļi un upes Vidzemē', 'Salacgrīva, Limbaži, Cēsis un Valmiera · Gaujas un Salacas ūdens līmenis.'],
            'en' => ['VIDZEME', 'Weather and rivers in Vidzeme', 'Salacgrīva, Limbaži, Cēsis and Valmiera · water levels of the Gauja and the Salaca.'],
            'fi' => ['VIDZEME', 'Vidzemen sää ja joet', 'Salacgrīva, Limbaži, Cēsis ja Valmiera · Gaujan ja Salacan vedenkorkeus.'],
        ],
        'karte' => [
            'accent' => '#58a6ff', 'tags' => ['SVG', 'Open-Meteo', 'LVĢMC', 'Natural Earth'],
            'lv' => ['KARTE', 'Vidzeme dzīvajā kartē', 'Laikapstākļi, jūra un upes vienā kartē — 24 h atpakaļ un 24 h uz priekšu ar laika slīdni.'],
            'en' => ['MAP', 'Vidzeme on a living map', 'Weather, sea and rivers on one map — 24 h back and 24 h ahead with a time slider.'],
            'fi' => ['KARTTA', 'Vidzeme elävällä kartalla', 'Sää, meri ja joet yhdellä kartalla — 24 h taaksepäin ja eteenpäin aikaliukurilla.'],
        ],
        'hronika' => [
            'accent' => '#e3b341', 'tags' => ['git', 'CI', 'PHP', 'JSON'],
            'lv' => ['HRONIKA', 'Manalas Dungeon hronika', 'Vietnes vēsture, ko tā pieraksta pati: pagrieziena punkti no git vēstures un dzīvi skaitļi.'],
            'en' => ['CHRONICLE', 'The Manalas Dungeon Chronicle', 'The site’s history, written by itself: milestones from the git history and live figures.'],
            'fi' => ['KRONIKKA', 'Manalas Dungeonin kronikka', 'Sivuston historia, jonka se kirjoittaa itse: virstanpylväät git-historiasta ja elävät luvut.'],
        ],
        'viesu_gramata' => [
            'accent' => '#d2a8ff', 'tags' => ['PHP', 'MySQL'],
            'lv' => ['VIESU GRĀMATA', 'Atstāj ziņu', 'Sveiciens, ieteikums vai saite — katrs ieraksts tiek izlasīts.'],
            'en' => ['GUESTBOOK', 'Leave a message', 'A greeting, a tip or a link — every entry is read.'],
            'fi' => ['VIERASKIRJA', 'Jätä viesti', 'Tervehdys, vinkki tai linkki — jokainen viesti luetaan.'],
        ],
    ];
    if (str_starts_with($s, 'case_') && function_exists('tapaus')) {
        $c = tapaus(substr($s, 5), $lang);
        if ($c === null) {
            return null;
        }
        $kick = ['lv' => 'GADĪJUMA IZPĒTE', 'en' => 'CASE STUDY', 'fi' => 'CASE-TARINA'][$lang] ?? 'CASE STUDY';
        return ['kicker' => $kick, 'title' => (string) $c['title'], 'sub' => (string) $c['summary'],
                'tags' => array_slice($c['tags'], 0, 5), 'accent' => (string) $c['accent']];
    }
    if (!isset($k[$s][$lang])) {
        return null;
    }
    [$kicker, $title, $sub] = $k[$s][$lang];
    return ['kicker' => $kicker, 'title' => $title, 'sub' => $sub, 'tags' => $k[$s]['tags'], 'accent' => $k[$s]['accent']];
}

/**
 * Kortin sisällön tunniste (8 heksamerkkiä): osa tiedostonimeä, joten kuva vaihtuu itsestään,
 * kun teksti tai ulkoasu (JK_VERSIO) muuttuu, eikä vanhaa tarvitse tyhjentää.
 * @param array{kicker: string, title: string, sub: string, tags: list<string>, accent: string} $c
 */
function jakokuva_tunniste(array $c): string
{
    return substr(sha1(JK_VERSIO . json_encode($c)), 0, 8);
}

/** Sivukortin tiedostonimi og/-kansiossa: <sivu>-<kieli>-<tunniste>.png. */
function jakokuva_nimi(string $s, string $lang): ?string
{
    $c = jakokuva_sivu($s, $lang);
    return $c === null ? null : $s . '-' . $lang . '-' . jakokuva_tunniste($c) . '.png';
}

/**
 * Jakokuvan osoite (absoluuttinen, kuten Open Graph vaatii).
 * Repoon piirretty kuva (scripts/jakokuvat.php → og/) jaetaan GitHubin kautta; muuten
 * /og/<nimi>.png, jonka ensimmäinen haku menee og.php:lle (.htaccess, kun tiedostoa ei vielä ole).
 */
function jakokuva_url(string $s, string $lang): string
{
    $n = jakokuva_nimi($s, $lang);
    return $n === null ? jakokuva_ulkoinen('images/portfolio_linkedin.jpg') : jakokuva_ulkoinen('og/' . $n);
}

/**
 * Ziņas-päivityksen kortti tietokantarivistä (virsraksts, teksts, izveidots).
 * @param array<string, mixed> $r
 * @return array{kicker: string, title: string, sub: string, tags: list<string>, accent: string}
 */
function jakokuva_zina_kortti(array $r, string $lang): array
{
    $pv = (new DateTimeImmutable((string) $r['izveidots'], new DateTimeZone('Europe/Helsinki')))->format('d.m.Y');
    return ['kicker' => (['lv' => 'ZIŅAS', 'en' => 'NEWS', 'fi' => 'PÄIVITYKSET'][$lang] ?? 'NEWS') . ' · ' . $pv,
            'title' => (string) $r['virsraksts'], 'sub' => zina_ote((string) $r['teksts'], $lang),
            'tags' => [], 'accent' => '#e05561'];
}

/**
 * Ziņas-päivityksen jakokuva (päivitykset ilman omaa kuvaa).
 * @param array<string, mixed> $r
 */
function jakokuva_zina_url(array $r, string $lang): string
{
    return SITE_URL . 'og/zina-' . (int) $r['id'] . '-' . $lang . '-' . jakokuva_tunniste(jakokuva_zina_kortti($r, $lang)) . '.png';
}

/** og:image-, mitat-, alt- ja twitter:card-tagit yhdellä kertaa. */
function jakokuva_tagit(string $url, string $alt): string
{
    $u = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $a = htmlspecialchars($alt, ENT_QUOTES, 'UTF-8');
    return "<meta name=\"image\" property=\"og:image\" content=\"$u\">\n<meta property=\"og:image:secure_url\" content=\"$u\">\n"
         . "<meta property=\"og:image:type\" content=\"image/png\">\n"
         . "<meta property=\"og:image:width\" content=\"" . JK_W . "\">\n<meta property=\"og:image:height\" content=\"" . JK_H . "\">\n"
         . "<meta property=\"og:image:alt\" content=\"$a\">\n<meta name=\"twitter:card\" content=\"summary_large_image\">\n";
}

/** @return array{0: int, 1: int, 2: int} */
function jk_rgb(string $hex): array
{
    $h = ltrim($hex, '#');
    return [(int) hexdec(substr($h, 0, 2)), (int) hexdec(substr($h, 2, 2)), (int) hexdec(substr($h, 4, 2))];
}

/** Tekstin leveys pikseleinä. */
function jk_leveys(float $size, string $font, string $text): int
{
    $b = imagettfbbox($size, 0, $font, $text);
    return $b === false ? 0 : (int) ($b[2] - $b[0]);
}

/**
 * Rivitys sanoittain annettuun leveyteen; liian pitkä loppu katkaistaan "…":lla.
 * @return list<string>
 */
function jk_rivita(string $text, float $size, string $font, int $max, int $maxLines): array
{
    $words = preg_split('/\s+/u', trim($text)) ?: [];
    $lines = [];
    $cur = '';
    foreach ($words as $w) {
        $try = $cur === '' ? $w : "$cur $w";
        if (jk_leveys($size, $font, $try) <= $max || $cur === '') {
            $cur = $try;
            continue;
        }
        $lines[] = $cur;
        $cur = $w;
    }
    if ($cur !== '') {
        $lines[] = $cur;
    }
    if (count($lines) > $maxLines) {
        $lines = array_slice($lines, 0, $maxLines);
        $last = $lines[$maxLines - 1];
        while ($last !== '' && jk_leveys($size, $font, $last . '…') > $max) {
            $last = mb_substr($last, 0, -1);
        }
        $lines[$maxLines - 1] = rtrim($last, " ,.;:—-") . '…';
    }
    return $lines;
}

/**
 * Piirtää kortin PNG:ksi.
 * @param array{kicker: string, title: string, sub: string, tags: list<string>, accent: string} $c
 */
function jakokuva_png(array $c): string
{
    $dir   = dirname(__DIR__) . '/fonts/og/';
    $serif = $dir . 'PlayfairDisplay-Bold.ttf';
    $mono  = $dir . 'JetBrainsMono-Medium.ttf';
    $monoB = $dir . 'JetBrainsMono-Bold.ttf';
    $sans  = $dir . 'NunitoSans-Regular.ttf';

    $im = imagecreatetruecolor(JK_W, JK_H);
    if ($im === false) {
        return '';
    }
    imagealphablending($im, true);
    imageantialias($im, true);
    $col = static fn(string $hex, int $alpha = 0): int => (int) imagecolorallocatealpha($im, ...[...jk_rgb($hex), $alpha]);

    /* Tausta: tumma pystyliukuväri ja korostusvärin hehku oikeassa yläkulmassa */
    for ($y = 0; $y < JK_H; $y++) {
        $t = $y / JK_H;
        $r = (int) (11 + (22 - 11) * $t); $g = (int) (15 + (28 - 15) * $t); $b = (int) (20 + (40 - 20) * $t);
        imageline($im, 0, $y, JK_W, $y, (int) imagecolorallocate($im, $r, $g, $b));
    }
    /* Korostusvärin pehmeä hehku oikeassa yläkulmassa: lasketaan pienenä ja venytetään (ei renkaita) */
    [$ar, $ag, $ab] = jk_rgb($c['accent']);
    $gw = 200; $gh = 105;
    $glow = imagecreatetruecolor($gw, $gh);
    if ($glow !== false) {
        imagealphablending($glow, false);
        imagesavealpha($glow, true);
        for ($gy = 0; $gy < $gh; $gy++) {
            for ($gx = 0; $gx < $gw; $gx++) {
                $d = sqrt((($gx - 180) / 120) ** 2 + (($gy - 6) / 85) ** 2);
                $a = 127 - (int) round(max(0.0, 1 - $d) ** 1.8 * 62);
                imagesetpixel($glow, $gx, $gy, (int) imagecolorallocatealpha($glow, $ar, $ag, $ab, $a));
            }
        }
        imagecopyresampled($im, $glow, 0, 0, 0, 0, JK_W, JK_H, $gw, $gh);
        imagedestroy($glow);
    }

    /* Yläreuna: Latvian lippu pienenä ja sivuston nimi */
    $x0 = 80;
    imagefilledrectangle($im, $x0, 70, $x0 + 44, 77, $col('#9e3039'));
    imagefilledrectangle($im, $x0, 78, $x0 + 44, 81, $col('#ffffff'));
    imagefilledrectangle($im, $x0, 82, $x0 + 44, 89, $col('#9e3039'));
    imagettftext($im, 22, 0, $x0 + 62, 89, $col('#c9d1d9'), $mono, 'manalasdungeon.lv');

    /* Kicker */
    imagettftext($im, 20, 0, $x0, 170, $col($c['accent']), $monoB, '$ ' . $c['kicker']);

    /* Otsikko: koko pienenee, kunnes mahtuu kolmelle riville */
    $max = 1040;
    $size = 64;
    do {
        $lines = jk_rivita($c['title'], $size, $serif, $max, 99);
        if (count($lines) <= 2 || $size <= 46) {
            break;
        }
        $size -= 6;
    } while (true);
    $lines = jk_rivita($c['title'], $size, $serif, $max, 3);
    $y = 170 + (int) ($size * 1.55);
    foreach ($lines as $ln) {
        imagettftext($im, $size, 0, $x0, $y, $col('#ffffff'), $serif, $ln);
        $y += (int) ($size * 1.36);
    }

    /* Alaotsikko */
    $y += 6;
    foreach (jk_rivita($c['sub'], 25, $sans, $max, 2) as $ln) {
        imagettftext($im, 25, 0, $x0, $y, $col('#b6c0cb'), $sans, $ln);
        $y += 40;
    }

    /* Alarivi: tagit pilleinä ja tekijä */
    $tx = $x0;
    $ty = 540;
    foreach ($c['tags'] as $tag) {
        $w = jk_leveys(18, $mono, $tag) + 32;
        if ($tx + $w > 880) {
            break;
        }
        imagefilledrectangle($im, $tx, $ty - 30, $tx + $w, $ty + 12, $col('#ffffff', 120));
        imagerectangle($im, $tx, $ty - 30, $tx + $w, $ty + 12, $col('#3a4656'));
        imagettftext($im, 18, 0, $tx + 16, $ty, $col('#d4dbe3'), $mono, $tag);
        $tx += $w + 12;
    }
    $who = 'Marko Nakari';
    imagettftext($im, 22, 0, JK_W - 80 - jk_leveys(22, $sans, $who), $ty, $col('#8d98a5'), $sans, $who);

    /* Korostusraita alareunassa */
    imagefilledrectangle($im, 0, JK_H - 8, JK_W, JK_H, $col($c['accent']));

    ob_start();
    imagepng($im, null, 6);
    $png = (string) ob_get_clean();
    imagedestroy($im);
    return $png;
}

/**
 * Valmis kuva välimuistista tai piirrettynä (tallentaa data/og/).
 * @param array{kicker: string, title: string, sub: string, tags: list<string>, accent: string} $c
 */
function jakokuva_tiedosto(array $c): ?string
{
    if (!function_exists('imagettftext')) {
        return null;
    }
    $dir = dirname(__DIR__) . '/data/og';
    $f = $dir . '/' . substr(sha1(JK_VERSIO . json_encode($c)), 0, 20) . '.png';
    if (is_file($f)) {
        return $f;
    }
    $png = jakokuva_png($c);
    if ($png === '') {
        return null;
    }
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $tmp = $f . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, $png) === false || !@rename($tmp, $f)) {
        @unlink($tmp);
        return null;
    }
    @chmod($f, 0644);
    return $f;
}
