<?php
/**
 * includes/taivas.php — sääosion "taivas": kapea koristepaneeli, joka näyttää paikan oikean
 * vuorokaudenajan ja sään (Vitrupe, Vidzeme). Vaihe lasketaan auringon asemasta (date_sun_info),
 * sää Open-Meteon säätyyppikoodista. Kaikki piirretään CSS:llä (taivas.css): liukuväritaivas,
 * aurinko kaarellaan, kuu ja tähdet, revontulet, pilvet, utu, sade, lumi ja salamat. Ei JavaScriptiä, kiinteä
 * korkeus (ei asettelun hyppyä). Teksti on omalla taustallaan, joten kontrasti pysyy kaikissa tiloissa.
 *
 * Revontulet näkyvät vain, kun niitä voisi oikeasti nähdä: yö, enintään puolipilvistä ja NOAA:n
 * planetaarinen Kp-indeksi tällä hetkellä vähintään 5− (scripts/laika_dati.py → laiks.json aurora.kp_now).
 * Vidzemen leveysasteella revontulet näkyvät pohjoistaivaalla yleensä vasta Kp 5:stä alkaen.
 * Esikatselu: ?revontulet (tai ?revontulet=1…3 voimakkuuden mukaan).
 */
require_once __DIR__ . '/laiks_apu.php';

/**
 * Vuorokauden vaihe ja auringon paikka.
 * @return array{vaihe: string, aurinko: ?float}  vaihe: yo | aamu | paiva | ilta; aurinko 0–1 nousta laskuun (päivällä)
 */
function taivas_vaihe(int $nyt, float $lat, float $lon): array
{
    $i = date_sun_info($nyt, $lat, $lon);
    $nousu = $i['sunrise']; $lasku = $i['sunset'];
    if (!is_int($nousu) || !is_int($lasku)) {                          // napapäivä tai -yö
        return ['vaihe' => $i['sunrise'] === true ? 'paiva' : 'yo', 'aurinko' => $i['sunrise'] === true ? 0.5 : null];
    }
    // Kesällä aurinko ei laske merenkulkuhämärän alle: koko yö on hämärää (valoisat yöt), ei pimeää
    $alku = is_int($i['nautical_twilight_begin']) ? $i['nautical_twilight_begin'] : ($i['nautical_twilight_begin'] === true ? PHP_INT_MIN : $nousu - 3600);
    $loppu = is_int($i['nautical_twilight_end']) ? $i['nautical_twilight_end'] : ($i['nautical_twilight_end'] === true ? PHP_INT_MAX : $lasku + 3600);
    $kultainen = 40 * 60;                                              // kultainen tunti nousun jälkeen / ennen laskua
    /* Valoisa yö (hämärä ei pääty): ennen nousua yön puoliväliin asti on vielä iltahämärää ja laskun jälkeen
       puolivälistä alkaen jo aamuhämärää. date_sun_info() valitsee päivän PHP:n aikavyöhykkeen mukaan, joten
       ilman tätä keskiyön jälkeinen hetki tulkittaisiin vyöhykkeestä riippuen illaksi tai aamuksi. */
    if ($i['nautical_twilight_end'] === true) {
        if ($nyt < $nousu && $nyt < intdiv($lasku - 86400 + $nousu, 2)) { return ['vaihe' => 'ilta', 'aurinko' => null]; }
        if ($nyt > $lasku && $nyt > intdiv($lasku + $nousu + 86400, 2)) { return ['vaihe' => 'aamu', 'aurinko' => null]; }
    }
    $paikka = max(0.0, min(1.0, ($nyt - $nousu) / max(1, $lasku - $nousu)));
    if ($nyt < $alku || $nyt > $loppu) { return ['vaihe' => 'yo', 'aurinko' => null]; }
    if ($nyt < $nousu + $kultainen) { return ['vaihe' => 'aamu', 'aurinko' => $nyt >= $nousu ? $paikka : null]; }
    if ($nyt > $lasku - $kultainen) { return ['vaihe' => 'ilta', 'aurinko' => $nyt <= $lasku ? $paikka : null]; }
    return ['vaihe' => 'paiva', 'aurinko' => $paikka];
}

/** @return array<string, array<string, string>> */
function taivas_tekstit(): array
{
    return [
        'lv' => ['yo' => 'nakts', 'aamu' => 'rītausma', 'paiva' => 'diena', 'ilta' => 'krēsla', 'nyt' => 'tagad', 'revontulet' => 'ziemeļblāzma'],
        'en' => ['yo' => 'night', 'aamu' => 'dawn', 'paiva' => 'day', 'ilta' => 'dusk', 'nyt' => 'now', 'revontulet' => 'northern lights'],
        'fi' => ['yo' => 'yö', 'aamu' => 'aamuhämärä', 'paiva' => 'päivä', 'ilta' => 'iltahämärä', 'nyt' => 'nyt', 'revontulet' => 'revontulia'],
    ];
}

/**
 * Nykyhetken Kp-indeksi Vitrupen säädatasta (aurora.kp_now), jos data on alle 3 tuntia vanhaa; muuten null.
 * Kp on koko maapallon arvo, joten sama luku käy Vitrupelle, Vidzemelle ja kartalle.
 */
function taivas_kp(?int $nyt = null): ?float
{
    $f = dirname(__DIR__) . '/vitrupe/data/laiks.json';
    $raw = is_readable($f) ? @file_get_contents($f) : false;
    $d = $raw !== false ? json_decode($raw, true) : null;
    if (!is_array($d) || !is_numeric($d['aurora']['kp_now'] ?? null) || !is_string($d['updated'] ?? null)) { return null; }
    $p = strtotime($d['updated']);
    return $p !== false && ($nyt ?? time()) - $p <= 3 * 3600 ? (float) $d['aurora']['kp_now'] : null;
}

/** Revontulten voimakkuus 0–3: 0 = ei näy (päivä, hämärä, pilvistä tai Kp alle 5−), 1 = Kp 5−…, 2 = Kp 6−…, 3 = Kp 7−… */
function taivas_revontulet(string $vaihe, string $saa, ?float $kp): int
{
    if ($vaihe !== 'yo' || !in_array($saa, ['clear', 'partly'], true) || $kp === null || $kp < 4.67) { return 0; }
    return $kp >= 6.67 ? 3 : ($kp >= 5.67 ? 2 : 1);
}

/** Esikatselu ?revontulet[=1…3]: voimakkuus tai 0. */
function taivas_esikatselu(): int
{
    if (!isset($_GET['revontulet'])) { return 0; }
    $v = is_string($_GET['revontulet']) ? (int) $_GET['revontulet'] : 0;
    return $v >= 1 && $v <= 3 ? $v : 3;
}

/** Revontulikerros: kolme verhoa eri syvyyksillä (taivas.css). */
function taivas_revontulet_html(int $voima): string
{
    return $voima > 0 ? '<span class="taivas__revontulet taivas__revontulet--' . $voima . '"><i></i><i></i><i></i></span>' : '';
}

/**
 * Taivaspaneeli. $current: Open-Meteon nykyhetki (code, temp, wind). Tyhjä, jos säätyyppiä ei ole.
 * @param array<string, mixed> $current
 */
function taivas_html(array $current, float $lat, float $lon, string $lang, string $paikka, ?int $nyt = null, bool $meri = true, float|false|null $kp = false): string
{
    if (!isset($current['code']) || !is_numeric($current['code'])) { return ''; }
    $nyt ??= time();
    $v = taivas_vaihe($nyt, $lat, $lon);
    [$saa] = wx_code($current['code']);
    if ($kp === false) { $kp = taivas_kp($nyt); }                     // false = lue laiks.json:sta
    $voima = taivas_revontulet($v['vaihe'], $saa, $kp);
    if (($esi = taivas_esikatselu()) > 0) {                            // esikatselu: selkeä yö ja revontulet
        $v = ['vaihe' => 'yo', 'aurinko' => null];
        if (!in_array($saa, ['clear', 'partly'], true)) { $saa = 'clear'; }
        $voima = $esi;
    }
    $tx = taivas_tekstit()[$lang] ?? taivas_tekstit()['lv'];
    $koodit = wx_common_texts($lang)['codes'];
    $tuuli = is_numeric($current['wind'] ?? null) ? (float) $current['wind'] : 0.0;
    $tumma = $v['vaihe'] === 'yo' || $v['vaihe'] === 'ilta' || in_array($saa, ['thunder'], true);

    $kerrokset = '';
    if ($v['vaihe'] === 'yo' && in_array($saa, ['clear', 'partly'], true)) { $kerrokset .= '<span class="taivas__tahdet"></span>'; }
    $kerrokset .= taivas_revontulet_html($voima);
    if ($v['aurinko'] !== null && !in_array($saa, ['overcast', 'fog', 'rain', 'drizzle', 'snow', 'thunder'], true)) {
        $x = round(8 + $v['aurinko'] * 84, 1);                           // vasemmalta oikealle, kaarena ylös ja alas
        $y = round(78 - sin($v['aurinko'] * M_PI) * 58, 1);
        $kerrokset .= '<span class="taivas__aurinko" style="left:' . $x . '%;top:' . $y . '%"></span>';
    } elseif ($v['vaihe'] === 'yo' && in_array($saa, ['clear', 'partly'], true)) {
        $kerrokset .= '<span class="taivas__kuu"></span>';
    }
    if (in_array($saa, ['partly', 'overcast', 'drizzle', 'rain', 'snow', 'thunder'], true)) {
        $kerrokset .= '<span class="taivas__pilvet' . ($saa === 'partly' ? '' : ' taivas__pilvet--paksu') . '"></span>';
    }
    if ($saa === 'fog') { $kerrokset .= '<span class="taivas__utu"></span><span class="taivas__utu taivas__utu--2"></span>'; }
    if (in_array($saa, ['drizzle', 'rain', 'thunder'], true)) { $kerrokset .= '<span class="taivas__sade' . ($saa === 'drizzle' ? ' taivas__sade--tihku' : '') . '"></span>'; }
    if ($saa === 'snow') { $kerrokset .= '<span class="taivas__lumi"></span><span class="taivas__lumi taivas__lumi--2"></span>'; }
    if ($saa === 'thunder') { $kerrokset .= '<span class="taivas__salama"></span>'; }
    $kerrokset .= $meri ? '<span class="taivas__meri"></span>' : taivas_mets();

    $teksti = $paikka . ' ' . $tx['nyt'] . ': ' . $tx[$v['vaihe']] . ' · ' . mb_strtolower($koodit[$saa] ?? '')
            . ($voima > 0 ? ' · ' . $tx['revontulet'] : '')
            . (is_numeric($current['temp'] ?? null) ? ' · ' . str_replace('-', '−', wx_num($current['temp'], 0, $lang)) . ' °C' : '');
    $luokat = 'taivas taivas--' . $v['vaihe'] . ' taivas--' . $saa . ($tumma || $voima > 0 ? ' taivas--tumma' : '') . ($tuuli >= 8 ? ' taivas--tuuli' : '')
            . ($voima > 0 ? ' taivas--revontulet' : '');
    return '<div class="' . $luokat . '"><div class="taivas__kerrokset" aria-hidden="true">' . $kerrokset . '</div>'
         . '<p class="taivas__teksti">' . wx_h($teksti) . '</p></div>';
}

/** Sisämaan horisontti: kuusimetsän siluetti (sama joka kerta, ei satunnaisuutta). */
function taivas_mets(): string
{
    $d = 'M0,60 L0,44';
    $x = 0;
    $k = 0;
    while ($x < 1200) {
        $k++;
        $lev = 14 + ($k * 7) % 11;                     // puun leveys 14–24
        $kork = 16 + ($k * 13) % 23;                   // korkeus 16–38
        $d .= ' L' . $x . ',' . (60 - 14) . ' L' . ($x + $lev / 2) . ',' . (60 - 14 - $kork) . ' L' . ($x + $lev) . ',' . (60 - 14);
        $x += $lev - 2;
    }
    $d .= ' L1200,44 L1200,60 Z';
    return '<svg class="taivas__mets" viewBox="0 0 1200 60" preserveAspectRatio="none" focusable="false"><path d="' . $d . '"/></svg>';
}
