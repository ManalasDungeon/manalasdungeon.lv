<?php
/**
 * Laatutiedot (data/laatu.json, scripts/laatu.py cronilla kerran tunnissa): saatavuus, viimeisin
 * testiajo testimäärineen, Lighthouse ja HTTP Observatory.
 *
 * testimaara() antaa sivujen tekstiin viimeisimmän testiajon todellisen määrän, joten lukuja ei
 * tarvitse päivittää käsin. Jos dataa ei ole (esim. testikopio), käytetään annettua oletusta.
 */

/** @return array<string, mixed>|null */
function laatu_data(): ?array
{
    static $data = false;
    if ($data === false) {
        $f = dirname(__DIR__) . '/data/laatu.json';
        $d = is_readable($f) ? json_decode((string) file_get_contents($f), true) : null;
        $data = is_array($d) ? $d : null;
    }
    return $data;
}

/** Testien määrä viimeisimmästä testiajosta (selain, phpunit, python, galleria) tai oletus. */
function testimaara(string $kind, int $fallback): int
{
    $c = laatu_data()['tests']['counts'][$kind] ?? null;
    return (is_array($c) && isset($c[1]) && is_numeric($c[1]) && (int) $c[1] > 0) ? (int) $c[1] : $fallback;
}

/**
 * Projektin kasvu git-historiasta (data/kasvu.json, scripts/kasvu.py julkaisun yhteydessä).
 * @return array<string, mixed>|null
 */
function kasvu_data(): ?array
{
    static $data = false;
    if ($data === false) {
        $f = dirname(__DIR__) . '/data/kasvu.json';
        $d = is_readable($f) ? json_decode((string) file_get_contents($f), true) : null;
        $data = (is_array($d) && !empty($d['days']) && is_array($d['days'])) ? $d : null;
    }
    return $data;
}

/**
 * Tietovirtakaavio lähdekoodista (data/tietovirta.json, scripts/tietovirta.py julkaisun yhteydessä).
 * @return array<string, mixed>|null
 */
function tietovirta_data(): ?array
{
    static $data = false;
    if ($data === false) {
        $f = dirname(__DIR__) . '/data/tietovirta.json';
        $d = is_readable($f) ? json_decode((string) file_get_contents($f), true) : null;
        $data = (is_array($d) && !empty($d['jobs']) && is_array($d['edges'] ?? null)) ? $d : null;
    }
    return $data;
}
