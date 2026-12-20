<?php
/**
 * includes/hiukkaset.php — etusivun hiukkasmaisema (hiukkaset.js).
 *
 * Palvelin päättää, millaisia hiukkasia etusivulla leijuu: Vitrupen oikea sää ja vuorokaudenaika
 * (vitrupe/data/laiks.json, scripts/laika_dati.py kerran tunnissa) sekä sivuston teema.
 *   lumi        sataa lunta (tai joulukausi / juhlapäivä: lipun väreissä)
 *   sade        sade tai ukkonen: ohuet pisarat tuulen kulmassa
 *   sumu        sumu: isoja, himmeitä utupilviä
 *   revontulet  yö, selkeää ja Kp ≥ 5− (laiks.json aurora.kp_now): revontuliverhot ja tähdet
 *   tahdet      yö: tähtipölyä ja välillä tähdenlento
 *   tulikarpaset kesän illat ja valoisat yöt
 *   kide        talvipäivä pakkasella: kimaltelevia jääkiteitä
 *   valo        muu päivä: hehkuvia valohiukkasia, jotka nousevat hitaasti
 * Tuuli (suunta ja voima) kääntyy näytölle: hiukkaset ajelehtivat sinne, minne Vitrupessa tuulee.
 * Vanha sää (yli 3 h) jätetään huomiotta: silloin vain vuorokaudenaika ja vuodenaika ratkaisevat.
 */
require_once __DIR__ . '/taivas.php';

const HK_LAT = 57.62;
const HK_LON = 24.38;

/**
 * @param array<string, mixed>|null $laiks  laiks.json purettuna (tai null)
 * @param string $teema  '' | 'juhla' (joulukortti, syntymäpäivä) | 'fi6' (sinivalkoinen) | 'flow'
 * @return array{tyyli: string, paletti: string, tuuli_x: float, tuuli_y: float, voima: float, vaihe: string}
 */
function hiukkaset_asetus(?array $laiks, int $nyt, string $teema = ''): array
{
    $vaihe = taivas_vaihe($nyt, HK_LAT, HK_LON)['vaihe'];
    $kk = (int) (new DateTimeImmutable('@' . $nyt))->setTimezone(new DateTimeZone('Europe/Riga'))->format('n');

    $cur = null;
    if ($laiks !== null && is_array($laiks['current'] ?? null)) {
        $paivitetty = is_string($laiks['updated'] ?? null) ? strtotime($laiks['updated']) : false;
        if ($paivitetty !== false && $nyt - $paivitetty <= 3 * 3600) { $cur = $laiks['current']; }
    }

    // Tuuli: meteorologinen suunta kertoo, MISTÄ tuulee; hiukkaset liikkuvat vastakkaiseen suuntaan.
    // Näytöllä itä = oikealle, etelä = alas.
    $tx = 0.0; $ty = 0.0; $voima = 0.0;
    if ($cur !== null && is_numeric($cur['wind'] ?? null) && is_numeric($cur['wind_dir'] ?? null)) {
        $voima = round(min(1.0, max(0.0, (float) $cur['wind'] / 12.0)), 3);   // 12 m/s = täysi
        $a = deg2rad((float) $cur['wind_dir']);
        $tx = round(-sin($a), 3) + 0.0;                                  // + 0.0: ei "-0"
        $ty = round(cos($a), 3) + 0.0;
    }

    $saa = $cur !== null && isset($cur['code']) ? wx_code($cur['code'])[0] : null;
    $talvi = in_array($kk, [12, 1, 2], true);
    $kesa = in_array($kk, [6, 7, 8], true);
    $pakkanen = $cur !== null && is_numeric($cur['temp'] ?? null) ? (float) $cur['temp'] <= 0.0 : $talvi;

    $kp = $cur !== null && is_array($laiks['aurora'] ?? null) && is_numeric($laiks['aurora']['kp_now'] ?? null) ? (float) $laiks['aurora']['kp_now'] : null;
    if ($teema === 'juhla' || $teema === 'fi6') {
        $tyyli = 'lumi';                                           // juhlakausien lumisade kuten ennenkin
    } elseif ($saa !== null && taivas_revontulet($vaihe, $saa, $kp) > 0) {
        $tyyli = 'revontulet';                                     // harvinainen: näkyy vain, kun revontulia voisi oikeasti nähdä
    } elseif ($saa === 'snow') {
        $tyyli = 'lumi';
    } elseif ($saa === 'rain' || $saa === 'drizzle' || $saa === 'thunder') {
        $tyyli = 'sade';
    } elseif ($saa === 'fog') {
        $tyyli = 'sumu';
    } elseif ($vaihe === 'yo') {
        $tyyli = $kesa ? 'tulikarpaset' : 'tahdet';
    } elseif ($vaihe === 'ilta' && $kesa) {
        $tyyli = 'tulikarpaset';
    } elseif ($pakkanen && ($talvi || $kk === 3 || $kk === 11)) {
        $tyyli = 'kide';
    } else {
        $tyyli = 'valo';
    }

    $paletti = match ($teema) { 'juhla' => 'lv', 'fi6' => 'fi', 'flow' => 'flow', default => 'luonto' };
    return ['tyyli' => $tyyli, 'paletti' => $paletti, 'tuuli_x' => $tx, 'tuuli_y' => $ty, 'voima' => $voima, 'vaihe' => $vaihe];
}

/**
 * Lukee Vitrupen säädatan levyltä (tai null).
 * @return array<string, mixed>|null
 */
function hiukkaset_laiks(): ?array
{
    $f = dirname(__DIR__) . '/vitrupe/data/laiks.json';
    $raw = is_file($f) ? @file_get_contents($f) : false;
    $d = $raw !== false ? json_decode($raw, true) : null;
    return is_array($d) ? $d : null;
}

/**
 * Canvas-elementti asetuksineen. Kiinteä koko näkymän kerros (position: fixed), joten asettelu ei siirry.
 * @param array{tyyli: string, paletti: string, tuuli_x: float, tuuli_y: float, voima: float, vaihe: string} $a
 */
function hiukkaset_html(array $a): string
{
    $attr = '';
    foreach (['tyyli' => $a['tyyli'], 'paletti' => $a['paletti'], 'tx' => $a['tuuli_x'], 'ty' => $a['tuuli_y'], 'voima' => $a['voima']] as $k => $v) {
        $attr .= ' data-' . $k . '="' . htmlspecialchars((string) $v, ENT_QUOTES) . '"';
    }
    return '<canvas class="hiukkaset" aria-hidden="true"' . $attr . '></canvas>';
}
