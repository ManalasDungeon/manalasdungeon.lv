<?php
/**
 * Tilapaneelin (/statuss) data ja pienet piirtoapurit.
 *
 * Data: data/tila.json (julkinen) ja ~/scripts/tila_yksityinen.json (vain passkeyllä kirjautuneelle,
 * verkkojuuren ulkopuolella). Molemmat kirjoittaa scripts/tila.py cronilla 5 minuutin välein.
 * Sivun katselut luetaan omasta laskurista (statistika-taulu), jos tietokanta on käytettävissä.
 */

/** @return array<string, mixed>|null */
function tila_data(): ?array
{
    static $data = false;
    if ($data === false) {
        $f = dirname(__DIR__) . '/data/tila.json';
        $d = is_readable($f) ? json_decode((string) file_get_contents($f), true) : null;
        $data = (is_array($d) && isset($d['updated'])) ? $d : null;
    }
    return $data;
}

/**
 * Ylläpidon osa. Polku verkkojuuren ulkopuolella (~/scripts), testeissä ympäristömuuttujasta.
 * @return array<string, mixed>|null
 */
function tila_yksityinen(): ?array
{
    $f = getenv('TILA_YKSITYINEN') ?: dirname(__DIR__, 2) . '/scripts/tila_yksityinen.json';
    $d = is_readable($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($d) ? $d : null;
}

/**
 * Onko kävijä passkeyllä kirjautunut ylläpitäjä? Istuntoa ei avata tavalliselle kävijälle:
 * vain jos selaimella on jo istuntoeväste (eli se on kirjautunut jonnekin sivustolla).
 */
function statuss_admin(): bool
{
    if (!isset($_COOKIE[session_name()]) || !is_file(dirname(__DIR__) . '/passkey/config.php')) {
        return false;
    }
    require_once dirname(__DIR__) . '/passkey/lib.php';
    return pk_is_authenticated();
}

/**
 * Sivun katselut päivittäin (oma laskuri) viimeiset $days päivää, vanhin ensin. null = ei tietokantaa.
 * @return array<string, int>|null
 */
function statuss_katselut(int $days = 30): ?array
{
    $cfg = dirname(__DIR__) . '/db_config.php';
    if (!is_file($cfg)) {
        return null;
    }
    require_once $cfg;
    $tz   = new DateTimeZone('Europe/Riga');
    $alku = (new DateTimeImmutable('today', $tz))->modify('-' . ($days - 1) . ' days');
    try {
        $s = db()->prepare("SELECT diena, SUM(skaits) AS n FROM statistika WHERE veids = 'sivu' AND diena >= ? GROUP BY diena");
        $s->execute([$alku->format('Y-m-d')]);
        $per = array_column($s->fetchAll(PDO::FETCH_ASSOC), 'n', 'diena');
    } catch (Throwable $e) {
        return null;
    }
    $out = [];
    for ($i = 0; $i < $days; $i++) {
        $d = $alku->modify("+$i days")->format('Y-m-d');
        $out[$d] = (int) ($per[$d] ?? 0);
    }
    return $out;
}

/**
 * Etusivun tilavalo: 'ok' (kaikki kunnossa), 'warn' (data vanhaa tai taustatyö myöhässä),
 * 'crit' (sivusto alhaalla) tai 'none' (ei dataa). Lukee vain valmiit JSON-tiedostot.
 */
function statuss_valo(): string
{
    $d = tila_data();
    if (!$d) {
        return 'none';
    }
    $lq = laatu_data();
    $st = (int) ($d['response']['status'] ?? 200);
    if (($lq['uptime']['status'] ?? null) === 'down' || $st >= 500) {
        return 'crit';
    }
    try {
        $age = time() - (new DateTimeImmutable((string) $d['updated']))->getTimestamp();
    } catch (Exception $e) {
        return 'none';
    }
    $late = array_filter(is_array($d['jobs'] ?? null) ? $d['jobs'] : [], static fn($j) => is_array($j) && ($j['state'] ?? '') === 'late');
    $cert = $d['security']['cert']['days'] ?? null;
    if (is_numeric($cert) && (int) $cert < 0) {
        return 'crit';
    }
    $hdrs = is_array($d['security']['headers'] ?? null) ? $d['security']['headers'] : [];
    $scan = is_array($lq['tests']['security'] ?? null) ? $lq['tests']['security'] : [];
    $secBad = (is_numeric($cert) && (int) $cert < 14) || in_array(false, $hdrs, true)
        || in_array('failure', [$scan['zap'] ?? null, $scan['codeql'] ?? null], true);
    return ($age > 20 * 60 || $late || $st !== 200 || $secBad) ? 'warn' : 'ok';
}

/** Värisävy raja-arvoista: ok / huom / kriit. */
function st_level(?float $v, float $warn, float $crit): string
{
    if ($v === null) { return 'none'; }
    return $v >= $crit ? 'crit' : ($v >= $warn ? 'warn' : 'ok');
}

/** Glances-tyylinen palkki [■■■■□□□□] (prosentti 0–100). Teksti arvoineen on palkin vieressä. */
function st_bar(?float $pct, string $level): string
{
    $w = $pct === null ? 0 : max(0, min(100, $pct));
    return '<span class="st-bar st-bar--' . h($level) . '" aria-hidden="true"><span style="width:' . round($w, 1) . '%"></span></span>';
}

/**
 * Viivakaavio SVG:nä (pinta + viiva). null-arvot katkaisevat viivan. Arvot data-attribuuttiin
 * kosketus-/hiiritunnistetta varten (statuss.js).
 *
 * @param list<float|int|null> $vals
 */
function st_spark(array $vals, string $label, string $cls = '', string $unit = ''): string
{
    $W = 600; $H = 90; $n = count($vals);
    $nums = array_values(array_filter($vals, static fn($v) => $v !== null));
    if ($n < 2 || !$nums) {
        return '';
    }
    $max = max($nums); $max = $max > 0 ? $max * 1.12 : 1;
    $x = static fn(int $i): float => round($i / ($n - 1) * $W, 1);
    $y = static fn(float $v): float => round($H - $v / $max * ($H - 4), 1);
    $segs = []; $cur = [];
    foreach ($vals as $i => $v) {
        if ($v === null) {
            if ($cur) { $segs[] = $cur; }
            $cur = [];
            continue;
        }
        $cur[] = [$x($i), $y((float) $v)];
    }
    if ($cur) { $segs[] = $cur; }
    $line = ''; $area = '';
    foreach ($segs as $seg) {
        if (count($seg) < 2) { continue; }
        $pts = implode('L', array_map(static fn(array $p): string => $p[0] . ' ' . $p[1], $seg));
        $line .= 'M' . $pts;
        $area .= 'M' . $seg[0][0] . ' ' . $H . 'L' . $pts . 'L' . $seg[count($seg) - 1][0] . ' ' . $H . 'Z';
    }
    $data = json_encode(array_map(static fn($v) => $v === null ? null : round((float) $v, 2), $vals));
    return '<svg class="st-spark ' . h($cls) . '" viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="none" role="img"'
         . ' aria-label="' . h($label) . '" data-vals="' . h((string) $data) . '" data-unit="' . h($unit) . '">'
         . '<path class="st-spark__area" d="' . $area . '"/>'
         . '<path class="st-spark__line" d="' . $line . '" vector-effect="non-scaling-stroke"/>'
         . '<line class="st-spark__cursor" x1="0" x2="0" y1="0" y2="' . $H . '" vector-effect="non-scaling-stroke"/>'
         . '</svg>';
}

function st_num(float $v, int $dec, string $lang): string
{
    return number_format($v, $dec, $lang === 'en' ? '.' : ',', $lang === 'en' ? ',' : ' ');
}

function st_bytes(float $b, string $lang): string
{
    $u = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    while ($b >= 1024 && $i < count($u) - 1) { $b /= 1024; $i++; }
    return st_num($b, $i >= 2 ? 1 : 0, $lang) . ' ' . $u[$i];
}

/** Kesto lyhyesti: 3 d 4 h / 5 h 12 min / 7 min. */
function st_dur(int $s, string $lang): string
{
    $d = intdiv($s, 86400); $h = intdiv($s % 86400, 3600); $m = intdiv($s % 3600, 60);
    $dl = ['lv' => 'd.', 'en' => 'd', 'fi' => 'pv'][$lang] ?? 'd';
    if ($d > 0) { return "$d $dl $h h"; }
    if ($h > 0) { return "$h h $m min"; }
    return max(1, $m) . ' min';
}
