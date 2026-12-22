<?php
/**
 * includes/zinas.php — Ziņas-päivitysten yhteiset apufunktiot:
 * blogisivu (blogi.php), yksittäisen päivityksen sivu (zina.php), RSS (rss.php) ja sivukartta (sitemap.php).
 *
 * Päivityksen osoite: https://manalasdungeon.lv/blogi/12-novembra-pedeja-lapa
 *   - numero (id) yksilöi päivityksen; otsikosta tehty loppuosa on vain luettavuutta varten,
 *     joten otsikon muuttaminen ei riko vanhoja linkkejä (zina.php ohjaa uuteen muotoon 301:llä).
 */

/** Otsikosta osoitteeseen sopiva osa: diakriitit pois, pienet kirjaimet, väliviivat. */
function zina_slug(string $otsikko): string
{
    $map = [
        'ā'=>'a','č'=>'c','ē'=>'e','ģ'=>'g','ī'=>'i','ķ'=>'k','ļ'=>'l','ņ'=>'n','š'=>'s','ū'=>'u','ž'=>'z',
        'Ā'=>'a','Č'=>'c','Ē'=>'e','Ģ'=>'g','Ī'=>'i','Ķ'=>'k','Ļ'=>'l','Ņ'=>'n','Š'=>'s','Ū'=>'u','Ž'=>'z',
        'ä'=>'a','ö'=>'o','å'=>'a','Ä'=>'a','Ö'=>'o','Å'=>'a','õ'=>'o','ü'=>'u','é'=>'e','è'=>'e',
    ];
    $s = mb_strtolower(strtr($otsikko, $map), 'UTF-8');
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim($s, '-');
    if (strlen($s) > 60) {
        $s = rtrim(substr($s, 0, 60), '-');
        $s = preg_replace('/-[^-]*$/', '', $s) ?: $s;      // ei katkaista sanaa kesken
    }
    return $s;
}

/**
 * Päivityksen siisti osoite: zina_url(['id'=>12,'virsraksts'=>'…'], 'fi')
 * @param array{id: int|string, virsraksts: string} $r
 */
function zina_url(array $r, string $lang = SITE_DEFAULT_LANG): string
{
    $slug = zina_slug((string)$r['virsraksts']);
    return SITE_URL . 'blogi/' . (int)$r['id'] . ($slug !== '' ? '-' . $slug : '')
         . ($lang === SITE_DEFAULT_LANG ? '' : '?lang=' . $lang);
}

/**
 * Blogikuvan kevyet rinnakkaisversiot: <nimi>.webp (täysi koko) ja <nimi>-900.webp (900 px leveä).
 * blogi_admin.php tekee ne latauksen yhteydessä (blogikuva_tee_webp), repon kuville ne on tehty valmiiksi.
 * Palauttaa [täysi, pieni] tiedostoniminä tai null, jos versiota ei ole.
 * @return array{0: ?string, 1: ?string}
 */
function blogikuva_webp(string $f): array
{
    $kansio = dirname(__DIR__) . '/blogi_kuvat/';
    $pohja = pathinfo($f, PATHINFO_FILENAME);
    if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'webp' || !is_file($kansio . $pohja . '.webp')) {
        return [null, null];
    }
    return [$pohja . '.webp', is_file($kansio . $pohja . '-900.webp') ? $pohja . '-900.webp' : null];
}

/**
 * Kuva päivityksen tekstiin: <picture>, jossa WebP-versiot (pieni ja täysi) ja alkuperäinen varalla.
 * Leveys ja korkeus tiedostosta: selain varaa kuvalle tilan jo ennen latautumista (ei CLS-hyppyä).
 */
function blogikuva(string $f, string $luokka, string $url = '/blogi_kuvat/'): string
{
    $koko = @getimagesize(dirname(__DIR__) . '/blogi_kuvat/' . $f);
    $wh = is_array($koko) && $koko[0] > 0 && $koko[1] > 0 ? ' width="' . (int)$koko[0] . '" height="' . (int)$koko[1] . '"' : '';
    $img = '<img src="' . $url . rawurlencode($f) . '"' . $wh . ' alt="" loading="lazy">';
    [$iso, $pieni] = blogikuva_webp($f);
    if ($iso !== null && is_array($koko)) {
        $srcset = ($pieni !== null && $koko[0] > 900 ? $url . rawurlencode($pieni) . ' 900w, ' : '') . $url . rawurlencode($iso) . ' ' . (int)$koko[0] . 'w';
        $img = '<picture><source type="image/webp" srcset="' . $srcset . '" sizes="(max-width: 760px) 92vw, 700px">' . $img . '</picture>';
    }
    return '<figure class="' . $luokka . '">' . $img . '</figure>';
}

/**
 * Tekee ladatusta JPG- tai PNG-kuvasta WebP-versiot (täysi koko ja 900 px) GD:llä. Hiljaa ohi, jos palvelimen
 * PHP:ssä ei ole WebP-tukea: sivut näyttävät silloin alkuperäisen kuvan.
 */
function blogikuva_tee_webp(string $polku): void
{
    if (!function_exists('imagewebp')) {
        return;
    }
    $koko = @getimagesize($polku);
    $tyyppi = is_array($koko) ? $koko[2] : 0;
    $kuva = match ($tyyppi) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($polku),
        IMAGETYPE_PNG  => @imagecreatefrompng($polku),
        default        => false,
    };
    if (!$kuva) {
        return;
    }
    imagepalettetotruecolor($kuva);
    imagealphablending($kuva, false);
    imagesavealpha($kuva, true);
    $pohja = dirname($polku) . '/' . pathinfo($polku, PATHINFO_FILENAME);
    @imagewebp($kuva, $pohja . '.webp', 76);
    if (imagesx($kuva) > 900) {
        $pieni = imagescale($kuva, 900);
        if ($pieni) {
            imagealphablending($pieni, false);
            imagesavealpha($pieni, true);
            @imagewebp($pieni, $pohja . '-900.webp', 76);
            imagedestroy($pieni);
        }
    }
    imagedestroy($kuva);
}

/** Renderöi päivityksen tekstin: suojaa HTML:n, rivinvaihdot, [kuva:tiedosto.jpg] → kuva (absoluuttinen polku). */
function zina_html(string $t): string
{
    $s = nl2br(htmlspecialchars($t, ENT_QUOTES, 'UTF-8'));
    $s = preg_replace_callback('/\[kuva:([A-Za-z0-9_\-.]+)\]/', static function ($m) {
        if (strpos($m[1], '..') !== false) return '';
        // leveys ja korkeus kuvatiedostosta: selain varaa kuvalle tilan jo ennen latautumista (ei CLS-hyppyä)
        return blogikuva($m[1], 'zina-fig');
    }, $s) ?? $s;
    // siistitään ylimääräiset rivinvaihdot kuvien ympäriltä
    $s = preg_replace('#(<br\s*/?>\s*)+<figure#', '<figure', $s) ?? $s;
    $s = preg_replace('#</figure>(\s*<br\s*/?>)+#', '</figure>', $s) ?? $s;
    return $s;
}

/** Ensimmäisen kuvan tiedostonimi (jakokuvaksi), tai null. */
function zina_kuva(string $t): ?string
{
    if (preg_match('/\[kuva:([A-Za-z0-9_\-.]+)\]/', $t, $m) && strpos($m[1], '..') === false) {
        return $m[1];
    }
    return null;
}

/**
 * Lyhyt ote kuvaukseksi (hakukoneet, some-jako). Päivitykset ovat usein kaksikielisiä:
 * latvia ensin, erottimen ⸻ jälkeen suomi — suomenkielisellä sivulla otetaan suomenkielinen osa.
 */
function zina_ote(string $t, string $lang, int $pituus = 160): string
{
    $osat = preg_split('/^\s*(⸻|—{2,}|-{4,})\s*$/mu', $t) ?: [$t];
    $teksti = ($lang === 'fi' && count($osat) > 1) ? $osat[1] : $osat[0];
    $teksti = preg_replace('/\[kuva:[^\]]*\]/', '', $teksti) ?? $teksti;
    $teksti = trim(preg_replace('/\s+/u', ' ', $teksti) ?? $teksti);
    if (mb_strlen($teksti) > $pituus) {
        $teksti = mb_substr($teksti, 0, $pituus);
        $teksti = preg_replace('/\s+\S*$/u', '', $teksti) . '…';
    }
    return $teksti;
}

/** Kuukausien nimet arkistoa varten. */
function zina_kuukausi(int $kk, string $lang): string
{
    static $N = [
        'lv' => ['janvāris','februāris','marts','aprīlis','maijs','jūnijs','jūlijs','augusts','septembris','oktobris','novembris','decembris'],
        'en' => ['January','February','March','April','May','June','July','August','September','October','November','December'],
        'fi' => ['tammikuu','helmikuu','maaliskuu','huhtikuu','toukokuu','kesäkuu','heinäkuu','elokuu','syyskuu','lokakuu','marraskuu','joulukuu'],
    ];
    $nimi = $N[$lang][$kk - 1] ?? (string)$kk;
    return mb_strtoupper(mb_substr($nimi, 0, 1)) . mb_substr($nimi, 1);
}
