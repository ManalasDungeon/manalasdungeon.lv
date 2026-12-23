<?php
/**
 * Julkinen luku-API: /api/v1/<polku> (.htaccess → api_v1.php). Kuvaus: includes/api_spec.php,
 * dokumentaatio: /api. Vain GET/HEAD (+ OPTIONS CORSia varten), ei avaimia eikä evästeitä.
 * Data tulee valmiista JSON-tiedostoista (cron) ja ziņas-päivitykset tietokannasta.
 * Virheet RFC 9457 -muodossa (application/problem+json).
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/laatu.php';
require_once __DIR__ . '/includes/statuss.php';
require_once __DIR__ . '/includes/api_spec.php';
require_once __DIR__ . '/includes/vitals.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
header('Access-Control-Expose-Headers: ETag, Last-Modified');
header('X-Robots-Tag: noindex');

/** @param array<string, mixed> $extra */
function api_problem(int $status, string $title, string $detail = '', array $extra = []): never
{
    http_response_code($status);
    header('Content-Type: application/problem+json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode(['type' => 'https://manalasdungeon.lv/api#errors', 'title' => $title, 'status' => $status]
        + ($detail !== '' ? ['detail' => $detail] : []) + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** JSON-vastaus ETagilla, välimuistiohjeella ja ehdollisella 304:llä. */
function api_json(mixed $data, int $maxAge, ?string $updated = null): never
{
    $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    $etag = '"' . substr(sha1($body), 0, 20) . '"';
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: public, max-age=' . $maxAge);
    header('ETag: ' . $etag);
    if ($updated !== null && ($t = strtotime($updated)) !== false) {
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $t) . ' GMT');
    }
    if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        exit;
    }
    header('Content-Length: ' . strlen($body));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        echo $body;
    }
    exit;
}

/** @return array<string, mixed>|null */
function api_file(string $rel): ?array
{
    $f = __DIR__ . '/' . $rel;
    $d = is_readable($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($d) ? $d : null;
}

function api_num(mixed $v): int|float|null
{
    return is_int($v) || is_float($v) ? $v : (is_numeric($v) ? (float) $v : null);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    header('Access-Control-Max-Age: 86400');
    http_response_code(204);
    exit;
}
if ($method !== 'GET' && $method !== 'HEAD') {
    header('Allow: GET, HEAD, OPTIONS');
    api_problem(405, 'Method not allowed', 'This API is read-only.');
}

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$path = '/' . trim((string) preg_replace('#^/api/v1#', '', $path), '/');

switch ($path) {
    case '/':
        api_json(['name' => 'manalasdungeon.lv public API', 'version' => '1.0.0', 'docs' => SITE_URL . 'api',
            'openapi' => SITE_URL . 'api/v1/openapi.json',
            'endpoints' => array_map(static fn($p) => SITE_URL . 'api/v1' . $p, array_keys(api_spec()['paths']))], 3600);

    case '/openapi.json':
        api_json(api_spec(), 3600);

    case '/status':
        $t = tila_data();
        if (!$t) {
            api_problem(503, 'Data not available yet', 'The status collector has not written any data.');
        }
        $sec = is_array($t['security'] ?? null) ? $t['security'] : [];
        api_json([
            'state' => statuss_valo(),
            'updated' => $t['updated'],
            'response_ms' => isset($t['response']['ttfb_ms']) && is_numeric($t['response']['ttfb_ms']) ? (int) $t['response']['ttfb_ms'] : null,
            'account' => ['cpu_pct' => api_num($t['host']['cpu_pct'] ?? null), 'mem_pct' => api_num($t['host']['mem_pct'] ?? null),
                          'disk_pct' => api_num($t['host']['disk_pct'] ?? null)],
            'jobs' => array_values(array_map(static fn($j) => ['id' => (string) ($j['id'] ?? ''), 'every_min' => isset($j['every']) ? (int) $j['every'] : null,
                'last' => $j['last'] ?? null, 'state' => (string) ($j['state'] ?? 'missing'),
                'on_time_pct' => api_num($j['ok_pct'] ?? null), 'on_time_days' => isset($j['ok_days']) ? (int) $j['ok_days'] : null]
                + (isset($j['stale']) && is_array($j['stale']) ? ['stale' => array_values(array_map('strval', $j['stale'])), 'data' => $j['data'] ?? null] : []),
                array_filter((array) ($t['jobs'] ?? []), 'is_array'))),
            'backup' => (static function (mixed $b): array {
                $b = is_array($b) ? $b : [];
                $r = is_array($b['restore'] ?? null) ? $b['restore'] : null;
                return ['last' => $b['last'] ?? null, 'copies' => isset($b['count']) ? (int) $b['count'] : null,
                        'restore' => $r === null ? null : ['time' => $r['time'] ?? null, 'ok' => !empty($r['ok']),
                                                           'tables' => (int) ($r['tables'] ?? 0), 'rows' => (int) ($r['rows'] ?? 0)]];
            })($t['backup'] ?? null),
            'security' => ['cert_days' => isset($sec['cert']['days']) ? (int) $sec['cert']['days'] : null,
                           'headers' => is_array($sec['headers'] ?? null) ? $sec['headers'] : (object) [],
                           'securitytxt_days' => isset($sec['securitytxt']['days']) ? (int) $sec['securitytxt']['days'] : null],
        ], 60, (string) $t['updated']);

    case '/quality':
        $q = laatu_data();
        if (!$q) {
            api_problem(503, 'Data not available yet', 'The quality collector has not written any data.');
        }
        $tests = null;
        if (is_array($q['tests']['counts'] ?? null)) {
            $p = $a = 0;
            foreach ($q['tests']['counts'] as $c) { if (is_array($c) && count($c) === 2) { $p += (int) $c[0]; $a += (int) $c[1]; } }
            $tests = ['passing' => $p, 'total' => $a, 'conclusion' => (string) ($q['tests']['conclusion'] ?? ''),
                      'time' => $q['tests']['time'] ?? null, 'zap' => $q['tests']['security']['zap'] ?? null, 'codeql' => $q['tests']['security']['codeql'] ?? null];
        }
        $lh = $q['pagespeed']['pages']['/'] ?? null;
        api_json([
            'uptime_30d_pct' => api_num($q['uptime']['pct'] ?? null),
            'tests' => $tests,
            'lighthouse' => is_array($lh) ? array_intersect_key($lh, array_flip(['performance', 'accessibility', 'best-practices', 'seo'])) : null,
            'observatory' => isset($q['observatory']['grade']) ? (string) $q['observatory']['grade'] : null,
        ], 300, isset($q['updated']) ? (string) $q['updated'] : null);

    case '/vitals':
        $v = vitals_kooste();
        if ($v === null) {
            api_problem(503, 'Data not available yet', 'Web Vitals are not available.');
        }
        $arvo = static fn(?int $x, string $m): int|float|null => $x === null ? null : ($m === 'cls' ? round($x / 1000, 3) : $x);
        $metrics = [];
        foreach (array_keys(VITALS_RAJAT) as $m) {
            $a = $v['laitteet']['all']['mittarit'][$m] ?? ['p75' => null, 'n' => 0, 'jakauma' => [0, 0, 0]];
            [$g, $ni, $po] = $a['jakauma'];
            $metrics[$m] = [
                'unit' => $m === 'cls' ? 'score' : 'ms',
                'p75' => $arvo($a['p75'], $m),
                'rating' => ['ok' => 'good', 'warn' => 'needs-improvement', 'crit' => 'poor', 'none' => null][vitals_taso($a['p75'], $m)],
                'samples' => $a['n'],
                'distribution_pct' => ['good' => $g, 'needs_improvement' => $ni, 'poor' => $po],
                'p75_by_device' => ['mobile' => $arvo($v['laitteet']['mobile']['mittarit'][$m]['p75'] ?? null, $m),
                                    'desktop' => $arvo($v['laitteet']['desktop']['mittarit'][$m]['p75'] ?? null, $m)],
                'thresholds' => ['good' => $arvo(VITALS_RAJAT[$m][0], $m), 'poor' => $arvo(VITALS_RAJAT[$m][1], $m)],
            ];
        }
        api_json([
            'window_days' => (int) ($v['paivat'] ?? VITALS_JAKSO),
            'updated' => $v['paivitetty'] ?? null,
            'samples' => (int) $v['n'],
            'metrics' => $metrics,
            'lcp_by_visit' => [   // ensikäynti: fontit ja tyylit verkosta; paluukäynti: selaimen välimuistista
                'first' => ['p75' => $v['kaynnit']['ensi']['lcp'] ?? null, 'samples' => (int) ($v['kaynnit']['ensi']['n'] ?? 0)],
                'returning' => ['p75' => $v['kaynnit']['paluu']['lcp'] ?? null, 'samples' => (int) ($v['kaynnit']['paluu']['n'] ?? 0)],
            ],
            'pages' => array_map(static fn(array $p) => ['path' => $p['sivu'], 'samples' => $p['n'],
                'lcp_ms' => $p['lcp'], 'inp_ms' => $p['inp'], 'cls' => $arvo($p['cls'], 'cls')], $v['sivut']),
        ], 300, isset($v['paivitetty']) ? (string) $v['paivitetty'] : null);

    case '/weather/vitrupe':
        $w = api_file('vitrupe/data/laiks.json');
        if (!$w) {
            api_problem(503, 'Data not available yet', 'The weather collector has not written any data.');
        }
        $tz  = new DateTimeZone('Europe/Riga');
        $si  = date_sun_info((new DateTimeImmutable('today 12:00', $tz))->getTimestamp(), 57.62, 24.38);   // kuten sääosio
        $iso = static fn(int $ts): string => (new DateTimeImmutable('@' . $ts))->setTimezone($tz)->format('c');
        api_json([
            'updated' => $w['updated'] ?? null,
            'location' => ['name' => 'Vitrupe', 'lat' => 57.62, 'lon' => 24.38, 'timezone' => 'Europe/Riga'],
            'current' => $w['current'] ?? null, 'observation' => $w['observation'] ?? null, 'forecast' => $w['forecast'] ?? [],
            'sea' => $w['sea'] ?? null, 'beach' => $w['beach'] ?? null, 'aurora' => $w['aurora'] ?? null,
            'sun' => is_int($si['sunrise']) && is_int($si['sunset']) ? ['sunrise' => $iso($si['sunrise']), 'sunset' => $iso($si['sunset'])] : null,
        ], 300, isset($w['updated']) ? (string) $w['updated'] : null);

    case '/weather/vidzeme':
        $v = api_file('vitrupe/data/vidzeme.json');
        if (!$v) {
            api_problem(503, 'Data not available yet', 'The weather collector has not written any data.');
        }
        api_json(['updated' => $v['updated'] ?? null, 'towns' => $v['towns'] ?? [], 'rivers' => $v['rivers'] ?? []],
            300, isset($v['updated']) ? (string) $v['updated'] : null);

    case '/news':
        $lang  = (string) ($_GET['lang'] ?? SITE_DEFAULT_LANG);
        $limit = (string) ($_GET['limit'] ?? '5');
        if (!in_array($lang, SITE_LANGS, true)) {
            api_problem(400, 'Invalid parameter', 'lang must be one of: ' . implode(', ', SITE_LANGS) . '.', ['parameter' => 'lang']);
        }
        if (!ctype_digit($limit) || (int) $limit < 1 || (int) $limit > 20) {
            api_problem(400, 'Invalid parameter', 'limit must be an integer from 1 to 20.', ['parameter' => 'limit']);
        }
        if (!is_file(__DIR__ . '/db_config.php')) {
            api_problem(503, 'Database not available');
        }
        require_once __DIR__ . '/db_config.php';
        require_once __DIR__ . '/includes/zinas.php';
        try {
            $s = db()->prepare("SELECT id, virsraksts, teksts, izveidots FROM zinas WHERE publicets = 1 AND kategorija = 'zina'
                                ORDER BY izveidots DESC, id DESC LIMIT " . (int) $limit);
            $s->execute();
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            api_problem(503, 'Database not available');
        }
        $tz = new DateTimeZone('Europe/Helsinki');
        api_json(['lang' => $lang, 'items' => array_map(static fn(array $r) => [
            'id' => (int) $r['id'], 'title' => (string) $r['virsraksts'], 'url' => zina_url($r, $lang),
            'published' => (new DateTimeImmutable((string) $r['izveidots'], $tz))->format('c'),
            'excerpt' => zina_ote((string) $r['teksts'], $lang),
        ], $rows)], 300);

    default:
        api_problem(404, 'Not found', 'Unknown endpoint. See ' . SITE_URL . 'api for the list.');
}
