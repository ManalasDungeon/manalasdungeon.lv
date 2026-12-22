<?php
/**
 * includes/saakaavio.php — 48 tunnin aikasarjakaaviot inline-SVG:nä (Vidzeme ja Vitrupe).
 *
 * Data tulee scripts/laika_dati.py:n tuntisarjoista (Open-Meteo, edelliset 24 h + seuraavat 24 h):
 *   - sk_saa():   lämpötila (viiva värjätty lämpötilan mukaan) + tuulen suunta ja nopeus nuolina
 *   - sk_meri():  merenpinta (vuorovesi + ilmanpaine + tuuli, mallista) + aallonkorkeus
 *   - sk_joki():  joen vedenkorkeus 48 h pienenä käyränä (LVĢMC:n mittausasema)
 * PHP piirtää kaavion valmiiksi, joten se näkyy ilman JavaScriptiä. saakaavio.js lisää osoittimen ja
 * näppäimistön (nuolet) tuntikohtaiselle lukemalle. Ei ulkoisia kirjastoja (CSP: vain omat skriptit).
 */
require_once __DIR__ . '/laiks_apu.php';

/** @return array<string, mixed> */
function sk_tekstit(string $lang): array
{
    $T = [
        'lv' => ['now' => 'tagad', 'temp' => 'Temperatūra', 'wind' => 'Vējš', 'level' => 'Jūras līmenis', 'waves' => 'Viļņi',
                 'mean' => 'vidējais līmenis', 'hint' => 'Pārvietojiet kursoru vai bultiņu taustiņus, lai redzētu katru stundu.',
                 'aria_w' => '%s: pirms 24 h %s °C, tagad %s °C, pēc 24 h %s °C. Vējš tagad %s m/s, %s.',
                 'aria_s' => 'Jūras līmenis: pirms 24 h %s cm, tagad %s cm, pēc 24 h %s cm. Viļņi tagad %s m.',
                 'aria_r' => '%s: pēdējās 48 h no %s līdz %s cm, tagad %s cm.', 'h48' => '48 h'],
        'en' => ['now' => 'now', 'temp' => 'Temperature', 'wind' => 'Wind', 'level' => 'Sea level', 'waves' => 'Waves',
                 'mean' => 'mean level', 'hint' => 'Move the pointer or use the arrow keys to see each hour.',
                 'aria_w' => '%s: 24 h ago %s °C, now %s °C, in 24 h %s °C. Wind now %s m/s, %s.',
                 'aria_s' => 'Sea level: 24 h ago %s cm, now %s cm, in 24 h %s cm. Waves now %s m.',
                 'aria_r' => '%s: over the last 48 h from %s to %s cm, now %s cm.', 'h48' => '48 h'],
        'fi' => ['now' => 'nyt', 'temp' => 'Lämpötila', 'wind' => 'Tuuli', 'level' => 'Merenpinta', 'waves' => 'Aallot',
                 'mean' => 'keskivesi', 'hint' => 'Liikuta osoitinta tai käytä nuolinäppäimiä nähdäksesi jokaisen tunnin.',
                 'aria_w' => '%s: 24 h sitten %s °C, nyt %s °C, 24 h päästä %s °C. Tuuli nyt %s m/s, %s.',
                 'aria_s' => 'Merenpinta: 24 h sitten %s cm, nyt %s cm, 24 h päästä %s cm. Aallot nyt %s m.',
                 'aria_r' => '%s: viimeisen 48 h aikana %s–%s cm, nyt %s cm.', 'h48' => '48 h'],
    ];
    return array_merge(wx_common_texts($lang), $T[$lang] ?? $T['lv']);
}

/**
 * Nykyhetken (kuluvan tunnin) indeksi sarjassa Riian aikaa. null = sarja ei kata nykyhetkeä (vanha data).
 * @param list<string> $times "YYYY-MM-DD HH:MM"
 */
function sk_nyt(array $times, ?DateTimeImmutable $now = null): ?int
{
    $now = ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('Europe/Riga'));
    $tunti = $now->format('Y-m-d H:00');
    $i = array_search($tunti, $times, true);
    return $i === false ? null : (int) $i;
}

/** Lämpötilan väri: syvä sininen (pakkanen) → syaani (0 °C) → vihreä → keltainen → punainen (helle). */
function sk_vari(float $t): string
{
    /** @var list<array{0: float, 1: array{0: int, 1: int, 2: int}}> $s */
    $s = [[-20.0, [75, 63, 168]], [-10.0, [58, 123, 213]], [0.0, [70, 175, 210]], [8.0, [76, 175, 122]],
          [16.0, [224, 184, 58]], [24.0, [238, 138, 58]], [32.0, [214, 69, 61]]];
    $c = $s[0][1];
    if ($t >= $s[count($s) - 1][0]) {
        $c = $s[count($s) - 1][1];
    } elseif ($t > $s[0][0]) {
        for ($i = 1; $i < count($s); $i++) {
            if ($t <= $s[$i][0]) {
                $k = ($t - $s[$i - 1][0]) / max(0.001, $s[$i][0] - $s[$i - 1][0]);
                $c = [0, 0, 0];
                for ($j = 0; $j < 3; $j++) { $c[$j] = (int) round($s[$i - 1][1][$j] + $k * ($s[$i][1][$j] - $s[$i - 1][1][$j])); }
                break;
            }
        }
    }
    return sprintf('#%02x%02x%02x', $c[0], $c[1], $c[2]);
}

/**
 * Yhtenäisen jakson alue pohjatasoon.
 * @param list<array{0: float, 1: float}> $jakso
 */
function sk_alue(array $jakso, float $pohja): string
{
    if (count($jakso) < 2) { return ''; }
    return 'M' . $jakso[0][0] . ',' . $pohja . ' L' . implode(' L', array_map(static fn(array $p): string => $p[0] . ',' . $p[1], $jakso))
         . ' L' . $jakso[count($jakso) - 1][0] . ',' . $pohja . ' Z ';
}

/**
 * Viivan polku (katkeaa puuttuvan arvon kohdalla) ja alue pohjatasoon.
 * @param array<int, mixed> $v
 * @return array{0: string, 1: string}
 */
function sk_polku(array $v, callable $x, callable $y, int $alku, int $loppu, float $pohja): array
{
    $viiva = $alue = '';
    $jakso = [];
    for ($i = $alku; $i <= $loppu; $i++) {
        if (!isset($v[$i]) || !is_numeric($v[$i])) {
            $alue .= sk_alue($jakso, $pohja);
            $jakso = [];
            continue;
        }
        $p = [round((float) $x($i), 1), round((float) $y((float) $v[$i]), 1)];
        $viiva .= ($jakso === [] ? ' M' : ' L') . $p[0] . ',' . $p[1];
        $jakso[] = $p;
    }
    $alue .= sk_alue($jakso, $pohja);
    return [trim($viiva), trim($alue)];
}

/** @param array<int, mixed> $v */
function sk_arvo(array $v, ?int $i): float|int|null
{
    return ($i !== null && isset($v[$i]) && is_numeric($v[$i])) ? $v[$i] : null;
}

/**
 * Yhteinen kehys: aika-akseli, tulevan osuuden tausta ja nyt-viiva.
 * @param list<string> $times
 * @param array<string, mixed> $T
 */
function sk_kehys(array $times, int $nyt, array $T, callable $x, float $yla, float $ala): string
{
    $n = count($times);
    $o = '<rect class="sk-future" x="' . round($x($nyt), 1) . '" y="' . $yla . '" width="' . round($x($n - 1) - $x($nyt), 1)
       . '" height="' . ($ala - $yla) . '"/>';
    foreach ($times as $i => $t) {
        $h = (int) substr($t, 11, 2);
        if ($h % 6 !== 0) { continue; }
        $lbl = $h === 0 ? $T['days'][(int) (new DateTimeImmutable(substr($t, 0, 10)))->format('w')] : sprintf('%02d', $h);
        $o .= '<line class="sk-vgrid" x1="' . round($x($i), 1) . '" x2="' . round($x($i), 1) . '" y1="' . $yla . '" y2="' . $ala . '"/>'
            . '<text class="sk-xlab' . ($h === 0 ? ' sk-xlab--day' : '') . '" x="' . round($x($i), 1) . '" y="' . ($ala + 14) . '">' . wx_h($lbl) . '</text>';
    }
    $xn = round($x($nyt), 1);
    $o .= '<line class="sk-now" x1="' . $xn . '" x2="' . $xn . '" y1="' . ($yla - 4) . '" y2="' . $ala . '"/>'
        . '<text class="sk-now__lbl" x="' . $xn . '" y="' . ($yla - 7) . '">' . wx_h($T['now']) . '</text>';
    return $o;
}

/**
 * Figuuri, jonka saakaavio.js tekee vuorovaikutteiseksi (data-sk: aika ja sarjat lukemaa varten).
 * @param list<string> $times
 * @param list<array<string, mixed>> $sarjat
 * @param array<string, mixed> $T
 */
function sk_figure(string $cls, string $svg, string $aria, array $times, array $sarjat, array $T, float $x0, float $x1, string $lang, int $nyt): string
{
    $data = ['t' => array_map(static function (string $t) use ($T): string {
                $d = new DateTimeImmutable(substr($t, 0, 10));
                return $T['days'][(int) $d->format('w')] . ' ' . substr($t, 11, 5);
            }, $times),
             'x0' => $x0, 'x1' => $x1, 'now' => $nyt, 's' => $sarjat, 'dirs' => $T['dirs'], 'dec' => $lang === 'en' ? '.' : ','];
    /* Fokus ja nimi ovat vierittyvällä sisäosalla: kapealla näytöllä se on näppäimistöllä vieritettävä alue
       (axe: scrollable-region-focusable). Näppäinkäsittely on figurella, jonne tapahtumat kuplivat. */
    return '<figure class="sk ' . $cls . '" data-sk="' . wx_h((string) json_encode($data, JSON_UNESCAPED_UNICODE)) . '">'
         . '<div class="sk-scroll" tabindex="0" role="group" aria-label="' . wx_h($aria . ' ' . $T['hint']) . '">' . $svg . '</div>'
         . '<div class="sk-tip" hidden></div></figure>';
}

/**
 * Lämpötila ja tuuli 48 h. Tyhjä merkkijono, jos data puuttuu tai on vanhaa.
 * @param array<string, mixed> $h {time, temp, wind, dir}
 */
function sk_saa(array $h, string $lang, string $id, string $nimi = '', ?DateTimeImmutable $now = null): string
{
    $times = array_values(array_map('strval', (array) ($h['time'] ?? [])));
    $temp = array_values((array) ($h['temp'] ?? []));
    $wind = array_values((array) ($h['wind'] ?? []));
    $dir = array_values((array) ($h['dir'] ?? []));
    $n = count($times);
    $nyt = sk_nyt($times, $now);
    $arvot = array_values(array_filter($temp, 'is_numeric'));
    if ($n < 12 || $nyt === null || count($arvot) < 6) { return ''; }
    $T = sk_tekstit($lang);

    $W = 640; $X0 = 40.0; $X1 = 626.0; $YT = 26.0; $YB = 146.0; $YA = 192.0;
    $x = static fn(int $i): float => $X0 + $i * ($X1 - $X0) / max(1, $n - 1);
    $tmin = (float) min($arvot); $tmax = (float) max($arvot);
    $span = max(6.0, $tmax - $tmin);
    $mid = ($tmin + $tmax) / 2;
    $lo = floor($mid - $span / 2 - 1); $hi = ceil($mid + $span / 2 + 1);
    $y = static fn(float $t): float => $YB - ($t - $lo) / ($hi - $lo) * ($YB - $YT);
    $askel = ($hi - $lo) <= 12 ? 2 : 5;

    $o = '<svg class="sk-svg" viewBox="0 0 ' . $W . ' 232" role="img" aria-hidden="true" focusable="false">';
    $o .= '<defs><linearGradient id="sk-g-' . wx_h($id) . '" gradientUnits="userSpaceOnUse" x1="0" y1="' . $YT . '" x2="0" y2="' . $YB . '">';
    for ($k = 0; $k <= 10; $k++) { $o .= '<stop offset="' . ($k / 10) . '" stop-color="' . sk_vari($hi - $k / 10 * ($hi - $lo)) . '"/>'; }
    $o .= '</linearGradient></defs>';
    $o .= sk_kehys($times, $nyt, $T, $x, $YT, $YB);
    for ($v = ceil($lo / $askel) * $askel; $v <= $hi; $v += $askel) {
        $yy = round($y($v), 1);
        $o .= '<line class="sk-grid' . ($v == 0 ? ' sk-grid--zero' : '') . '" x1="' . $X0 . '" x2="' . $X1 . '" y1="' . $yy . '" y2="' . $yy . '"/>'
            . '<text class="sk-ylab" x="' . ($X0 - 6) . '" y="' . ($yy + 4) . '">' . wx_h(str_replace('-', '−', wx_num($v, 0, $lang))) . '°</text>';
    }
    [$menneet, $alue] = sk_polku($temp, $x, $y, 0, $nyt, $YB);
    [$tulevat] = sk_polku($temp, $x, $y, $nyt, $n - 1, $YB);
    [, $alue2] = sk_polku($temp, $x, $y, $nyt, $n - 1, $YB);
    $g = 'url(#sk-g-' . wx_h($id) . ')';
    $o .= '<path class="sk-area" d="' . $alue . ' ' . $alue2 . '" fill="' . $g . '"/>'
        . '<path class="sk-line" d="' . $menneet . '" stroke="' . $g . '"/>'
        . '<path class="sk-line sk-line--future" d="' . $tulevat . '" stroke="' . $g . '"/>';
    // Tuuli 3 tunnin välein: nuoli osoittaa minne tuuli puhaltaa, koko ja väri nopeuden mukaan
    for ($i = 0; $i < $n; $i += 3) {
        $s = sk_arvo($wind, $i); $d = sk_arvo($dir, $i);
        if ($s === null || $d === null) { continue; }
        $sk = round(0.75 + min((float) $s, 15.0) / 15 * 0.6, 2);
        $taso = $s < 4 ? 'calm' : ($s < 8 ? 'mod' : ($s < 12 ? 'fresh' : 'strong'));
        $o .= '<g class="sk-arrow sk-arrow--' . $taso . '" transform="translate(' . round($x($i), 1) . ' ' . $YA . ') rotate(' . (((int) $d + 180) % 360) . ') scale(' . $sk . ')">'
            . '<path d="M0,-10 L6,3 L1.8,1.4 L1.8,10 L-1.8,10 L-1.8,1.4 L-6,3 Z"/></g>'
            . '<text class="sk-wlab" x="' . round($x($i), 1) . '" y="' . ($YA + 28) . '">' . wx_h(wx_num($s, 0, $lang)) . '</text>';
    }
    $o .= '<text class="sk-rowlab" x="' . ($X0 - 6) . '" y="' . ($YA + 4) . '">m/s</text>';
    $o .= '<line class="sk-cross" x1="0" x2="0" y1="' . $YT . '" y2="' . ($YA + 18) . '" visibility="hidden"/>'
        . '<circle class="sk-dot" r="5" cx="0" cy="0" visibility="hidden"/></svg>';

    $nytT = sk_arvo($temp, $nyt);
    $aria = sprintf($T['aria_w'], $nimi !== '' ? $nimi : $T['temp'],
        wx_num(sk_arvo($temp, max(0, $nyt - 24)), 0, $lang), wx_num($nytT, 0, $lang), wx_num(sk_arvo($temp, min($n - 1, $nyt + 24)), 0, $lang),
        wx_num(sk_arvo($wind, $nyt), 0, $lang), wx_dir(sk_arvo($dir, $nyt), $T['dirs']));
    $ys = array_map(static fn($v) => is_numeric($v) ? round($y((float) $v), 1) : null, $temp);
    return sk_figure('sk--saa', $o, $aria, $times, [
        ['k' => $T['temp'], 'u' => '°C', 'd' => 1, 'v' => $temp, 'y' => $ys, 'c' => array_map(static fn($v) => is_numeric($v) ? sk_vari((float) $v) : null, $temp)],
        ['k' => $T['wind'], 'u' => 'm/s', 'd' => 0, 'v' => $wind, 'dir' => $dir],
    ], $T, $X0, $X1, $lang, $nyt);
}

/**
 * Merenpinta (cm keskivedestä) ja aallonkorkeus 48 h.
 * @param array<string, mixed> $h {time, level, waves}
 */
function sk_meri(array $h, string $lang, string $id, ?DateTimeImmutable $now = null): string
{
    $times = array_values(array_map('strval', (array) ($h['time'] ?? [])));
    $lvl = array_values((array) ($h['level'] ?? []));
    $wav = array_values((array) ($h['waves'] ?? []));
    $n = count($times);
    $nyt = sk_nyt($times, $now);
    $arvot = array_values(array_filter($lvl, 'is_numeric'));
    if ($n < 12 || $nyt === null || count($arvot) < 6) { return ''; }
    $T = sk_tekstit($lang);

    $W = 640; $X0 = 40.0; $X1 = 626.0; $YT = 26.0; $YB = 146.0; $YA = 196.0;
    $x = static fn(int $i): float => $X0 + $i * ($X1 - $X0) / max(1, $n - 1);
    $lo = min(-10.0, (float) min($arvot)); $hi = max(10.0, (float) max($arvot));
    $pad = max(4.0, ($hi - $lo) * 0.12);
    $lo = floor(($lo - $pad) / 5) * 5; $hi = ceil(($hi + $pad) / 5) * 5;
    $y = static fn(float $v): float => $YB - ($v - $lo) / ($hi - $lo) * ($YB - $YT);
    $askel = ($hi - $lo) <= 40 ? 10 : 20;

    $o = '<svg class="sk-svg" viewBox="0 0 ' . $W . ' 236" role="img" aria-hidden="true" focusable="false">';
    $o .= sk_kehys($times, $nyt, $T, $x, $YT, $YB);
    for ($v = ceil($lo / $askel) * $askel; $v <= $hi; $v += $askel) {
        $yy = round($y($v), 1);
        $o .= '<line class="sk-grid' . ($v == 0 ? ' sk-grid--zero' : '') . '" x1="' . $X0 . '" x2="' . $X1 . '" y1="' . $yy . '" y2="' . $yy . '"/>'
            . '<text class="sk-ylab" x="' . ($X0 - 6) . '" y="' . ($yy + 4) . '">' . wx_h(str_replace('-', '−', wx_num($v, 0, $lang))) . '</text>';
    }
    $y0 = round($y(0), 1);
    $o .= '<text class="sk-zero__lbl" x="' . ($X1 - 4) . '" y="' . ($y0 - 5) . '">' . wx_h($T['mean']) . '</text>';
    [$menneet, $alue] = sk_polku($lvl, $x, $y, 0, $nyt, $y0);
    [$tulevat, $alue2] = sk_polku($lvl, $x, $y, $nyt, $n - 1, $y0);
    $o .= '<path class="sk-area sk-area--sea" d="' . $alue . ' ' . $alue2 . '"/>'
        . '<path class="sk-line sk-line--sea" d="' . $menneet . '"/>'
        . '<path class="sk-line sk-line--sea sk-line--future" d="' . $tulevat . '"/>';
    // Aallot 3 tunnin välein pylväinä (asteikko 0–1,5 m)
    for ($i = 0; $i < $n; $i += 3) {
        $a = sk_arvo($wav, $i);
        if ($a === null) { continue; }
        $hh = round(max(1.5, min(1.5, (float) $a) / 1.5 * 30), 1);
        $o .= '<rect class="sk-wave" x="' . round($x($i) - 5, 1) . '" y="' . ($YA - $hh) . '" width="10" height="' . $hh . '" rx="2"/>'
            . '<text class="sk-wlab" x="' . round($x($i), 1) . '" y="' . ($YA + 16) . '">' . wx_h(wx_num($a, 1, $lang)) . '</text>';
    }
    $o .= '<text class="sk-rowlab" x="' . ($X0 - 6) . '" y="' . ($YA - 6) . '">m</text>';
    $o .= '<line class="sk-cross" x1="0" x2="0" y1="' . $YT . '" y2="' . $YA . '" visibility="hidden"/>'
        . '<circle class="sk-dot sk-dot--sea" r="5" cx="0" cy="0" visibility="hidden"/></svg>';

    $aria = sprintf($T['aria_s'], wx_num(sk_arvo($lvl, max(0, $nyt - 24)), 0, $lang), wx_num(sk_arvo($lvl, $nyt), 0, $lang),
        wx_num(sk_arvo($lvl, min($n - 1, $nyt + 24)), 0, $lang), wx_num(sk_arvo($wav, $nyt), 1, $lang));
    $ys = array_map(static fn($v) => is_numeric($v) ? round($y((float) $v), 1) : null, $lvl);
    return sk_figure('sk--meri', $o, $aria, $times, [
        ['k' => $T['level'], 'u' => 'cm', 'd' => 0, 'v' => $lvl, 'y' => $ys],
        ['k' => $T['waves'], 'u' => 'm', 'd' => 1, 'v' => $wav],
    ], $T, $X0, $X1, $lang, $nyt);
}

/**
 * Joen vedenkorkeus 48 h pienenä käyränä (ei vuorovaikutusta). Tyhjä, jos pisteitä on liian vähän.
 * @param array<int, mixed> $series
 */
function sk_joki(array $series, string $lang, string $nimi): string
{
    /** @var list<array{0: string, 1: float|int}> $pts */
    $pts = array_values(array_filter($series, static fn($p) => is_array($p) && count($p) === 2 && is_numeric($p[1] ?? null)));
    if (count($pts) < 3) { return ''; }
    $T = sk_tekstit($lang);
    $t0 = strtotime((string) $pts[0][0]); $t1 = strtotime((string) $pts[count($pts) - 1][0]);
    if ($t0 === false || $t1 === false || $t1 <= $t0) { return ''; }
    $v = array_map(static fn($p) => (float) $p[1], $pts);
    $lo = min($v); $hi = max($v);
    if ($hi - $lo < 4) { $m = ($hi + $lo) / 2; $lo = $m - 2; $hi = $m + 2; }
    $W = 220; $H = 54; $X0 = 4.0; $X1 = 186.0; $YT = 6.0; $YB = 46.0;
    $d = $a = '';
    foreach ($pts as $i => $p) {
        $tt = strtotime((string) $p[0]);
        $xx = round($X0 + (($tt === false ? $t0 : $tt) - $t0) / ($t1 - $t0) * ($X1 - $X0), 1);
        $yy = round($YB - ((float) $p[1] - $lo) / ($hi - $lo) * ($YB - $YT), 1);
        $d .= ($i ? ' L' : 'M') . $xx . ',' . $yy;
    }
    $a = $d . ' L' . $X1 . ',' . $YB . ' L' . $X0 . ',' . $YB . ' Z';
    $last = $v[count($v) - 1];
    $ly = round($YB - ($last - $lo) / ($hi - $lo) * ($YB - $YT), 1);
    $aria = sprintf($T['aria_r'], $nimi, wx_num(min($v), 0, $lang), wx_num(max($v), 0, $lang), wx_num($last, 0, $lang));
    return '<svg class="sk-river" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . wx_h($aria) . '">'
         . '<path class="sk-river__area" d="' . $a . '"/><path class="sk-river__line" d="' . $d . '"/>'
         . '<circle class="sk-river__dot" cx="' . $X1 . '" cy="' . $ly . '" r="3.5"/>'
         . '<text class="sk-river__lab" x="' . ($X1 + 6) . '" y="' . ($YT + 6) . '">' . wx_h(wx_num(max($v), 0, $lang)) . '</text>'
         . '<text class="sk-river__lab" x="' . ($X1 + 6) . '" y="' . $YB . '">' . wx_h(wx_num(min($v), 0, $lang)) . '</text>'
         . '<text class="sk-river__lab sk-river__lab--span" x="' . $X0 . '" y="' . ($H - 0.5) . '">' . wx_h($T['h48']) . '</text>'
         . '</svg>';
}
