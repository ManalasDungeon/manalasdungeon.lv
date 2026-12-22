<?php
declare(strict_types=1);
/**
 * Varmuuskopion palautustestin apufunktiot (palautustesti.php käyttää, PalautusTest testaa).
 * Ei omaa suoritettavaa koodia: tiedoston voi ladata turvallisesti.
 */

/**
 * Jakaa varmuuskopion SQL:n lauseiksi. varmuuskopio.php päättää jokaisen lauseen rivinvaihtoon (";\n"), ja
 * PDO::quote() suojaa merkkijonojen rivinvaihdot (\n), joten ";\n" ei voi esiintyä datan sisällä.
 * @return list<string>
 */
function palautus_lauseet(string $sql): array
{
    $out = [];
    foreach (explode(";\n", str_replace("\r\n", "\n", $sql)) as $osa) {
        $rivit = array_filter(explode("\n", $osa), static fn(string $r): bool => trim($r) !== '' && !str_starts_with(ltrim($r), '--'));
        $lause = trim(implode("\n", $rivit));
        if ($lause !== '') {
            $out[] = $lause;
        }
    }
    return $out;
}

/**
 * Odotetut rivimäärät taulukoittain suoraan varmuuskopiosta: CREATE TABLE luo taulun (0 riviä),
 * jokainen INSERT INTO `t` VALUES (…),(…) lisää monikkojen määrän. varmuuskopio.php kirjoittaa monikot
 * omille riveilleen muodossa "),\n(".
 * @param list<string> $lauseet
 * @return array<string, int>
 */
function palautus_odotetut(array $lauseet): array
{
    $taulut = [];
    foreach ($lauseet as $l) {
        if (preg_match('/^CREATE TABLE `((?:[^`]|``)+)`/', $l, $m)) {
            $taulut[str_replace('``', '`', $m[1])] = 0;
        } elseif (preg_match('/^INSERT INTO `((?:[^`]|``)+)` VALUES\n/', $l, $m)) {
            $t = str_replace('``', '`', $m[1]);
            $taulut[$t] = ($taulut[$t] ?? 0) + substr_count($l, "),\n(") + 1;
        }
    }
    ksort($taulut);
    return $taulut;
}

/**
 * Palautuskohteen suoja: testikanta ei saa olla tuotantokanta, ja nimessä pitää lukea "palautus" tai "restore",
 * jotta väärä asetus ei voi tyhjentää oikeaa tietokantaa. Palauttaa virheen tai null, jos kohde kelpaa.
 */
function palautus_kohde_virhe(string $testi, string $tuotanto): ?string
{
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $testi)) {
        return 'testikannan nimi puuttuu tai on virheellinen';
    }
    if (strcasecmp($testi, $tuotanto) === 0) {
        return 'testikanta on sama kuin tuotantokanta';
    }
    if (!preg_match('/palautus|restore/i', $testi)) {
        return 'testikannan nimessä pitää olla "palautus" tai "restore"';
    }
    return null;
}

/**
 * Vertaa odotetut ja palautetut rivimäärät.
 * @param array<string, int> $odotetut
 * @param array<string, int> $palautetut
 * @return list<string> erot luettavina riveinä (tyhjä = kaikki täsmää)
 */
function palautus_erot(array $odotetut, array $palautetut): array
{
    $erot = [];
    foreach ($odotetut as $t => $n) {
        if (!array_key_exists($t, $palautetut)) {
            $erot[] = "$t: taulu puuttuu";
        } elseif ($palautetut[$t] !== $n) {
            $erot[] = "$t: $n riviä odotettu, {$palautetut[$t]} palautui";
        }
    }
    foreach (array_diff_key($palautetut, $odotetut) as $t => $_) {
        $erot[] = "$t: ylimääräinen taulu";
    }
    return $erot;
}

/**
 * Sallitut lausetyypit: vain ne, joita varmuuskopio.php kirjoittaa, ja taulunimet ilman tietokantaetuliitettä.
 * Näin palautus pysyy testikannassa, vaikka käyttäjällä olisi oikeudet muihinkin kantoihin (esim. sama käyttäjä
 * kuin sivustolla): USE, CREATE/DROP DATABASE, `kanta`.`taulu` ja kaikki muut lauseet hylätään ennen palautusta.
 * @param list<string> $lauseet
 * @return list<string> hylätyt lauseet lyhennettyinä (tyhjä = kaikki kelpaavat)
 */
function palautus_kielletyt(array $lauseet): array
{
    $nimi = '`(?:[^`]|``)+`';
    $sallitut = [
        '/^SET NAMES utf8mb4$/',
        '/^SET FOREIGN_KEY_CHECKS=[01]$/',
        "/^DROP TABLE IF EXISTS $nimi$/",
        "/^CREATE TABLE $nimi \\(/",
        "/^INSERT INTO $nimi VALUES\n\\(/",
    ];
    $hylatyt = [];
    foreach ($lauseet as $l) {
        $ok = false;
        foreach ($sallitut as $re) {
            if (preg_match($re, $l)) { $ok = true; break; }
        }
        if (!$ok) {
            $hylatyt[] = mb_substr(preg_replace('/\s+/', ' ', $l) ?? '', 0, 60);
        }
    }
    return $hylatyt;
}

/** Uusin varmuuskopio kansiosta (nimen päiväys ratkaisee) tai null. */
function palautus_uusin(string $kansio): ?string
{
    $kaikki = glob(rtrim($kansio, '/') . '/manalas-*.sql.gz') ?: [];
    rsort($kaikki);
    return $kaikki[0] ?? null;
}
