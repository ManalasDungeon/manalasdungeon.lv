<?php
declare(strict_types=1);
/**
 * Varmuuskopion palautustesti cronille (kehityslistan kohta 6). Ajetaan viikoittain varmuuskopion jälkeen:
 *   1. uusin ~/varmuuskopiot/manalas-*.sql.gz: gzip-eheys (koko tiedosto puretaan)
 *   2. palautus ERILLISEEN testikantaan (asetukset ~/varmuuskopio/palautustesti_config.php, ei repossa)
 *   3. taulut ja rivimäärät verrataan varmuuskopioon ja sen manifestiin (manalas-*.json)
 *   4. testikanta tyhjennetään, tulos ~/varmuuskopiot/palautustesti.json (tila.py näyttää sen tilapaneelissa)
 *
 * SUOJA: testikanta ei saa olla tuotantokanta, ja sen nimessä pitää lukea "palautus" (esim. manalasd_palautus).
 * Tuotantokantaan otetaan yhteys vain sen nimen tarkistamiseksi; sinne ei kirjoiteta mitään.
 * Cron:  php -q ~/varmuuskopio/palautustesti.php     (esim. maanantaisin 4.30, varmuuskopion jälkeen)
 */

if (PHP_SAPI !== 'cli' && (isset($_SERVER['REQUEST_METHOD']) || isset($_SERVER['REMOTE_ADDR']))) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/palautus_lib.php';

$home     = dirname(__DIR__);
$dbConfig = getenv('MANALA_DB_CONFIG') ?: $home . '/public_html/db_config.php';
$kansio   = getenv('MANALA_BACKUP_DIR') ?: $home . '/varmuuskopiot';
$asetukset = getenv('MANALA_PALAUTUS_CONFIG') ?: __DIR__ . '/palautustesti_config.php';
$alku     = microtime(true);
/** @var array{time: string, backup: ?string, ok: bool, tables: int, rows: int, errors: list<string>, seconds?: float} $tulos */
$tulos    = ['time' => date('c'), 'backup' => null, 'ok' => false, 'tables' => 0, 'rows' => 0, 'errors' => []];

$valmis = static function () use (&$tulos, $kansio, $alku): never {
    $tulos['seconds'] = round(microtime(true) - $alku, 1);
    if (is_dir($kansio)) {
        $f = $kansio . '/palautustesti.json';
        file_put_contents($f . '.tmp', json_encode($tulos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
        @chmod($f . '.tmp', 0600);
        rename($f . '.tmp', $f);
    }
    $rivi = ($tulos['ok'] ? 'OK ' : 'VIRHE ') . ($tulos['backup'] ?? '-') . ' · ' . $tulos['tables'] . ' taulua · ' . $tulos['rows'] . ' riviä'
          . ($tulos['errors'] ? ' · ' . implode('; ', $tulos['errors']) : '');
    if ($tulos['ok']) { echo $rivi . "\n"; exit(0); }
    $e = defined('STDERR') ? STDERR : fopen('php://stderr', 'w');
    fwrite($e, $rivi . "\n");
    exit(1);
};

try {
    if (!is_file($asetukset)) {
        throw new RuntimeException('asetustiedosto puuttuu: ' . basename($asetukset));
    }
    $a = require $asetukset;
    if (!is_array($a)) {
        throw new RuntimeException('asetustiedosto ei palauta taulukkoa');
    }
    require $dbConfig;
    $tuotanto = (string) db()->query('SELECT DATABASE()')->fetchColumn();
    if (($v = palautus_kohde_virhe((string) ($a['db'] ?? ''), $tuotanto)) !== null) {
        throw new RuntimeException($v);
    }

    $tiedosto = palautus_uusin($kansio);
    if ($tiedosto === null) {
        throw new RuntimeException('varmuuskopioita ei löytynyt');
    }
    $tulos['backup'] = basename($tiedosto);
    $raaka = (string) file_get_contents($tiedosto);
    $sql = @gzdecode($raaka);
    if ($sql === false || $sql === '') {
        throw new RuntimeException('gzip-tiedosto on rikki tai tyhjä');
    }
    if (!str_contains($sql, 'SET FOREIGN_KEY_CHECKS=1;')) {
        throw new RuntimeException('varmuuskopio on katkennut (loppumerkintä puuttuu)');
    }
    $lauseet = palautus_lauseet($sql);
    if (($kielletyt = palautus_kielletyt($lauseet)) !== []) {
        throw new RuntimeException('varmuuskopiossa odottamaton lause, palautusta ei tehty: ' . $kielletyt[0]);
    }
    $odotetut = palautus_odotetut($lauseet);
    $manifesti = preg_replace('/\.sql\.gz$/', '.json', $tiedosto);
    if (is_string($manifesti) && is_file($manifesti)) {
        $m = json_decode((string) file_get_contents($manifesti), true);
        if (is_array($m['tables'] ?? null)) {
            foreach (palautus_erot(array_map('intval', $m['tables']), $odotetut) as $e) {
                $tulos['errors'][] = 'manifesti: ' . $e;
            }
        }
    }

    $testi = new PDO('mysql:host=' . ($a['host'] ?? 'localhost') . ';dbname=' . $a['db'] . ';charset=utf8mb4',
        (string) ($a['user'] ?? ''), (string) ($a['pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if (strcasecmp((string) $testi->query('SELECT DATABASE()')->fetchColumn(), (string) $a['db']) !== 0) {
        throw new RuntimeException('testikantaan ei saatu yhteyttä oikealla nimellä');
    }
    $tyhjenna = static function () use ($testi): void {
        $testi->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($testi->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$t, $tyyppi]) {
            $testi->exec(($tyyppi === 'VIEW' ? 'DROP VIEW ' : 'DROP TABLE ') . '`' . str_replace('`', '``', (string) $t) . '`');
        }
        $testi->exec('SET FOREIGN_KEY_CHECKS=1');
    };
    $tyhjenna();
    foreach ($lauseet as $l) {
        $testi->exec($l);
    }
    $palautetut = [];
    foreach ($testi->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$t, $tyyppi]) {
        if ($tyyppi === 'BASE TABLE') {
            $palautetut[(string) $t] = (int) $testi->query('SELECT COUNT(*) FROM `' . str_replace('`', '``', (string) $t) . '`')->fetchColumn();
        }
    }
    ksort($palautetut);
    $tulos['errors'] = array_merge($tulos['errors'], palautus_erot($odotetut, $palautetut));
    $tulos['tables'] = count($palautetut);
    $tulos['rows'] = array_sum($palautetut);
    $tyhjenna();                                      // testikanta jää tyhjäksi
    $tulos['ok'] = $tulos['errors'] === [];
} catch (Throwable $e) {
    $tulos['errors'][] = $e instanceof RuntimeException ? $e->getMessage() : get_class($e) . ': ' . $e->getMessage();
}
$valmis();
