<?php
/**
 * Elävät merkit GitHub-README:hen: shields.io "endpoint"-muotoinen JSON.
 *   https://img.shields.io/endpoint?url=https://manalasdungeon.lv/merkki.php?m=tests
 * Data tulee valmiista tiedostoista (data/laatu.json ja data/tila.json), joita cron-ajot päivittävät;
 * tämä tiedosto vain muotoilee. Ei salaisuuksia, ei rajoja eikä versionumeroita.
 */
require_once __DIR__ . '/includes/laatu.php';
require_once __DIR__ . '/includes/statuss.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: public, max-age=300');
header('X-Robots-Tag: noindex');

/**
 * @param array<string, mixed> $b
 */
function merkki_out(array $b): never
{
    echo json_encode(['schemaVersion' => 1] + $b + ['cacheSeconds' => 300], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** shields.io-värit raja-arvoista (korkeampi on parempi). */
function merkki_vari(float $v, float $ok, float $warn): string
{
    return $v >= $ok ? 'brightgreen' : ($v >= $warn ? 'yellow' : 'red');
}

$m  = (string) ($_GET['m'] ?? '');
$lq = laatu_data() ?? [];
$tl = tila_data() ?? [];
$na = ['label' => $m !== '' ? $m : 'badge', 'message' => 'n/a', 'color' => 'lightgrey'];

switch ($m) {
    case 'status':
        $v = statuss_valo();
        merkki_out(['label' => 'status', 'message' => ['ok' => 'all systems running', 'warn' => 'needs attention',
            'crit' => 'down', 'none' => 'unknown'][$v], 'color' => ['ok' => 'brightgreen', 'warn' => 'yellow',
            'crit' => 'red', 'none' => 'lightgrey'][$v]]);

    case 'uptime':
        $p = $lq['uptime']['pct'] ?? null;
        if (!is_numeric($p)) { merkki_out($na); }
        $p = (float) $p;
        merkki_out(['label' => 'uptime 30 d', 'message' => rtrim(rtrim(number_format($p, $p >= 99.995 ? 0 : 2, '.', ''), '0'), '.') . '%',
            'color' => merkki_vari($p, 99.9, 99.0)]);

    case 'tests':
        $c = $lq['tests']['counts'] ?? null;
        if (!is_array($c) || !$c) { merkki_out($na); }
        $pass = $all = 0;
        foreach ($c as $x) { if (is_array($x) && count($x) === 2) { $pass += (int) $x[0]; $all += (int) $x[1]; } }
        $ok = ($lq['tests']['conclusion'] ?? '') === 'success' && $pass === $all;
        merkki_out(['label' => 'tests', 'message' => $ok ? "$all passing" : "$pass / $all passing", 'color' => $ok ? 'brightgreen' : 'red']);

    case 'security':
        $s = $lq['tests']['security'] ?? [];
        $g = $lq['observatory']['grade'] ?? null;
        $parts = [];
        if (is_string($g)) { $parts[] = 'Observatory ' . $g; }
        $scans = array_filter([is_array($s) ? ($s['zap'] ?? null) : null, is_array($s) ? ($s['codeql'] ?? null) : null], 'is_string');
        if ($scans) { $parts[] = (in_array('failure', $scans, true) ? 'scan failed' : 'ZAP + CodeQL passing'); }
        if (!$parts) { merkki_out($na); }
        $bad = in_array('failure', $scans, true) || (is_string($g) && !str_starts_with($g, 'A'));
        merkki_out(['label' => 'security', 'message' => implode(' · ', $parts), 'color' => $bad ? 'red' : 'brightgreen']);

    case 'lighthouse':
        $s = $lq['pagespeed']['pages']['/'] ?? null;
        if (!is_array($s)) { merkki_out($na); }
        $keys = ['performance', 'accessibility', 'best-practices', 'seo'];
        $vals = array_map(static fn($k) => is_numeric($s[$k] ?? null) ? (int) $s[$k] : null, $keys);
        if (in_array(null, $vals, true)) { merkki_out($na); }
        merkki_out(['label' => 'Lighthouse (mobile)', 'message' => implode(' · ', $vals), 'color' => merkki_vari((float) min($vals), 90, 50)]);

    case 'response':
        $ms = $tl['response']['ttfb_ms'] ?? null;
        if (!is_numeric($ms)) { merkki_out($na); }
        merkki_out(['label' => 'response (TTFB)', 'message' => (int) $ms . ' ms', 'color' => (int) $ms < 600 ? 'brightgreen' : ((int) $ms < 1500 ? 'yellow' : 'red')]);

    default:
        http_response_code(404);
        merkki_out(['label' => 'badge', 'message' => 'unknown', 'color' => 'lightgrey', 'isError' => true]);
}
