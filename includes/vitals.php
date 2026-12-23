<?php
/**
 * includes/vitals.php — Web Vitals oikeilta kävijöiltä (analytics.js → vitals.php → tilapaneeli ja API).
 *
 * Yksi rivi on yhden sivunkatselun mittaus: sivu, laiteluokka (puhelin / tietokone näkymän leveydestä)
 * ja neljä aikaa, sekä tieto, tulivatko sivun tyylit selaimen välimuistista (ensi- vai paluukäynti). Ei evästeitä, ei IP-osoitetta, ei selaimen tietoja eikä tunnistetta.
 * Taulu luodaan automaattisesti ensimmäisellä mittauksella. Rivit poistetaan 90 päivän jälkeen.
 */

const VITALS_TAULU = "CREATE TABLE IF NOT EXISTS web_vitals (
    id      INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    aika    DATETIME NOT NULL,
    sivu    VARCHAR(100) NOT NULL,
    laite   ENUM('mobile','desktop') NOT NULL,
    kaynti  ENUM('ensi','paluu') NULL,
    lcp     MEDIUMINT UNSIGNED NULL,
    inp     MEDIUMINT UNSIGNED NULL,
    cls     SMALLINT UNSIGNED NULL,
    ttfb    MEDIUMINT UNSIGNED NULL,
    KEY aika (aika)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

const VITALS_PAIVARAJA  = 1000;   // mittauksia enintään vuorokaudessa (suoja täyttämistä vastaan)
const VITALS_SAILYTYS   = 90;     // päivää
const VITALS_JAKSO      = 28;     // kooste viimeisiltä 28 päivältä (kuten Chromen CrUX)
const VITALS_PUHELIN_PX = 768;    // näkymä kapeampi kuin tämä → puhelin

/** Googlen raja-arvot: [hyvä enintään, huono yli]. CLS tallennetaan tuhannesosina. */
const VITALS_RAJAT = [
    'lcp'  => [2500, 4000],   // ms
    'inp'  => [200, 500],     // ms
    'cls'  => [100, 250],     // 0,1 ja 0,25 tuhannesosina
    'ttfb' => [800, 1800],    // ms
];

/** Hyväksytyt arvoalueet (muut hylätään). */
const VITALS_YLARAJA = ['lcp' => 60000, 'inp' => 30000, 'cls' => 10000, 'ttfb' => 60000];

/** Lisää 12/2026 tulleen sarakkeen vanhaan tauluun (ensimmäinen kutsu julkaisun jälkeen). */
function vitals_paivita_taulu(PDO $db): void
{
    $on = $db->query("SHOW COLUMNS FROM web_vitals LIKE 'kaynti'")->fetchColumn();
    if ($on === false) {
        $db->exec("ALTER TABLE web_vitals ADD COLUMN kaynti ENUM('ensi','paluu') NULL AFTER laite");
    }
}

/**
 * Selaimen lähettämät luvut tarkistettuina: ms-kokonaisluvut, CLS tuhannesosina; puuttuva tai
 * mahdoton arvo → null. null kokonaan, jos yhtään mitattua aikaa ei ole.
 * @param array<string, mixed> $in
 * @return array{laite: string, kaynti: ?string, lcp: ?int, inp: ?int, cls: ?int, ttfb: ?int}|null
 */
function vitals_luvut(array $in): ?array
{
    $out = ['laite' => 'desktop', 'kaynti' => null, 'lcp' => null, 'inp' => null, 'cls' => null, 'ttfb' => null];
    $kv = $in['v'] ?? null;
    $out['kaynti'] = is_string($kv) ? (['e' => 'ensi', 'p' => 'paluu'][$kv] ?? null) : null;
    $w = filter_var($in['w'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20000]]);
    if ($w === false) {
        return null;
    }
    $out['laite'] = $w < VITALS_PUHELIN_PX ? 'mobile' : 'desktop';
    foreach (VITALS_YLARAJA as $k => $max) {
        $v = $in[$k] ?? null;
        if (!is_string($v) || !preg_match('/^\d{1,6}(\.\d{1,6})?$/', $v)) {
            continue;
        }
        $n = (int) round($k === 'cls' ? (float) $v * 1000 : (float) $v);
        if ($n <= $max) {
            $out[$k] = $n;
        }
    }
    return ($out['lcp'] ?? $out['inp'] ?? $out['ttfb']) === null ? null : $out;
}

/**
 * Tallentaa mittauksen (vuorokausiraja ja vanhojen rivien siivous).
 * @param array{laite: string, kaynti?: ?string, lcp: ?int, inp: ?int, cls: ?int, ttfb: ?int} $v
 */
function vitals_tallenna(PDO $db, string $sivu, array $v): bool
{
    $db->exec(VITALS_TAULU);
    vitals_paivita_taulu($db);
    $paiva = (int) $db->query('SELECT COUNT(*) FROM web_vitals WHERE aika >= CURDATE()')->fetchColumn();
    if ($paiva >= VITALS_PAIVARAJA) {
        return false;
    }
    $q = $db->prepare('INSERT INTO web_vitals (aika, sivu, laite, kaynti, lcp, inp, cls, ttfb) VALUES (NOW(), ?, ?, ?, ?, ?, ?, ?)');
    $q->execute([$sivu, $v['laite'], $v['kaynti'] ?? null, $v['lcp'], $v['inp'], $v['cls'], $v['ttfb']]);
    if (random_int(1, 50) === 1) {
        $db->exec('DELETE FROM web_vitals WHERE aika < (NOW() - INTERVAL ' . VITALS_SAILYTYS . ' DAY)');
    }
    return true;
}

/**
 * 75. persentiili (kuten CrUX ja PageSpeed): arvo, jota 75 % mittauksista ei ylitä.
 * @param list<int> $arvot
 */
function vitals_p75(array $arvot): ?int
{
    if (!$arvot) {
        return null;
    }
    sort($arvot);
    return $arvot[(int) ceil(0.75 * count($arvot)) - 1];
}

/**
 * Hyvä / kohtalainen / huono -osuudet prosentteina (summa 100).
 * @param list<int> $arvot
 * @return array{0: int, 1: int, 2: int}
 */
function vitals_jakauma(array $arvot, string $mittari): array
{
    [$hyva, $huono] = VITALS_RAJAT[$mittari];
    $n = count($arvot);
    if ($n === 0) {
        return [0, 0, 0];
    }
    $h = count(array_filter($arvot, static fn(int $x) => $x <= $hyva));
    $p = count(array_filter($arvot, static fn(int $x) => $x > $huono));
    $hp = (int) round($h / $n * 100);
    $pp = (int) round($p / $n * 100);
    return [$hp, max(0, 100 - $hp - $pp), $pp];
}

/** Arvon taso: ok (hyvä), warn (kohtalainen), crit (huono), none. */
function vitals_taso(?int $v, string $mittari): string
{
    if ($v === null) {
        return 'none';
    }
    [$hyva, $huono] = VITALS_RAJAT[$mittari];
    return $v <= $hyva ? 'ok' : ($v <= $huono ? 'warn' : 'crit');
}

/**
 * Kooste riveistä: kaikki laitteet yhdessä ja erikseen, sekä sivut (eniten mittauksia ensin).
 * Lisäksi LCP ensi- ja paluukäynneille erikseen (ensikäynnillä fontit ja tyylit ladataan verkosta).
 * @param list<array<string, mixed>> $rivit sivu, laite, kaynti, lcp, inp, cls, ttfb
 * @return array{n: int, laitteet: array<string, array{n: int, mittarit: array<string, array{p75: ?int, n: int, jakauma: array{0: int, 1: int, 2: int}}>}>, sivut: list<array{sivu: string, n: int, lcp: ?int, inp: ?int, cls: ?int}>, kaynnit: array<string, array{n: int, lcp: ?int}>}
 */
function vitals_laske(array $rivit, int $sivuja = 8): array
{
    $ryhmat = ['all' => [], 'mobile' => [], 'desktop' => []];
    $sivut = [];
    foreach ($rivit as $r) {
        $ryhmat['all'][] = $r;
        $ryhmat[$r['laite'] === 'mobile' ? 'mobile' : 'desktop'][] = $r;
        $sivut[(string) $r['sivu']][] = $r;
    }
    $sarake = static function (array $rr, string $k): array {
        $v = [];
        foreach ($rr as $r) {
            if ($r[$k] !== null) {
                $v[] = (int) $r[$k];
            }
        }
        return $v;
    };
    $laitteet = [];
    foreach ($ryhmat as $nimi => $rr) {
        $m = [];
        foreach (array_keys(VITALS_RAJAT) as $k) {
            $v = $sarake($rr, $k);
            $m[$k] = ['p75' => vitals_p75($v), 'n' => count($v), 'jakauma' => vitals_jakauma($v, $k)];
        }
        $laitteet[$nimi] = ['n' => count($rr), 'mittarit' => $m];
    }
    uasort($sivut, static fn(array $a, array $b) => count($b) <=> count($a));
    $sl = [];
    foreach (array_slice($sivut, 0, $sivuja, true) as $sivu => $rr) {
        $sl[] = ['sivu' => (string) $sivu, 'n' => count($rr), 'lcp' => vitals_p75($sarake($rr, 'lcp')),
                 'inp' => vitals_p75($sarake($rr, 'inp')), 'cls' => vitals_p75($sarake($rr, 'cls'))];
    }
    $kaynnit = [];
    foreach (['ensi', 'paluu'] as $kv) {
        $rr = array_values(array_filter($rivit, static fn(array $r): bool => ($r['kaynti'] ?? null) === $kv));
        $v = $sarake($rr, 'lcp');
        $kaynnit[$kv] = ['n' => count($v), 'lcp' => vitals_p75($v)];
    }
    return ['n' => count($rivit), 'laitteet' => $laitteet, 'sivut' => $sl, 'kaynnit' => $kaynnit];
}

/**
 * Kooste viimeisiltä VITALS_JAKSO päivältä tietokannasta, välimuistissa data/vitals.json-tiedostossa
 * (uusi lasku vain, kun tuli uusi mittaus tai päivä vaihtui). null = ei tietokantaa; n = 0, jos mittauksia ei vielä ole.
 * @return array<string, mixed>|null
 */
function vitals_kooste(): ?array
{
    $cfg = dirname(__DIR__) . '/db_config.php';
    if (!is_file($cfg)) {
        return null;
    }
    require_once $cfg;
    try {
        $db = db();
        $avain = $db->query("SELECT CONCAT(COALESCE(MAX(id), 0), '|', CURDATE()) FROM web_vitals")->fetchColumn();
    } catch (Throwable $e) {
        return vitals_laske([]) + ['paivat' => VITALS_JAKSO];   // taulua ei vielä ole (ensimmäinen mittaus luo sen)
    }
    $tiedosto = dirname(__DIR__) . '/data/vitals.json';
    $vanha = is_file($tiedosto) ? json_decode((string) file_get_contents($tiedosto), true) : null;
    if (is_array($vanha) && ($vanha['avain'] ?? null) === $avain) {
        return $vanha;
    }
    try {
        vitals_paivita_taulu($db);
        $q = $db->prepare('SELECT sivu, laite, kaynti, lcp, inp, cls, ttfb FROM web_vitals WHERE aika >= (NOW() - INTERVAL ? DAY)');
        $q->execute([VITALS_JAKSO]);
        $k = vitals_laske($q->fetchAll(PDO::FETCH_ASSOC));
    } catch (Throwable $e) {
        return null;
    }
    $k['avain'] = $avain;
    $k['paivat'] = VITALS_JAKSO;
    $k['paivitetty'] = gmdate('Y-m-d\TH:i:s\Z');
    if (is_dir(dirname(__DIR__) . '/data')) {
        $tmp = $tiedosto . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, (string) json_encode($k, JSON_UNESCAPED_SLASHES)) !== false) {
            @rename($tmp, $tiedosto);
        }
    }
    return $k;
}
